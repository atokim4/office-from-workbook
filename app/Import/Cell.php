<?php

namespace App\Import;

/** One non-empty cell, exactly as the file has it. */
final class Cell
{
    public const string OK = 'ok';

    public function __construct(
        public readonly int $row,
        public readonly int $col,
        public readonly string $at,
        public readonly string|int|float|bool $value,
        public readonly string $format = 'General',
        public readonly bool $isDate = false,
        public readonly ?string $formula = null,
        /** null for a plain cell, 'ok', or a sentence saying why the formula's value can't be trusted */
        public readonly ?string $formulaState = null,
        public readonly bool $calculatedHere = false,
        public readonly bool $crossedOut = false,
        public readonly bool $date1904 = false,
    ) {}

    public function isNumber(): bool
    {
        return is_int($this->value) || is_float($this->value);
    }

    public function isError(): bool
    {
        return is_string($this->value) && preg_match('~^#(REF!|N/A|VALUE!|DIV/0!|NAME\?|NUM!|NULL!|SPILL!|CALC!)$~', $this->value) === 1;
    }

    public function trusted(): bool
    {
        return ! $this->isError() && ($this->formulaState === null || $this->formulaState === self::OK);
    }

    public function text(): string
    {
        return match (true) {
            is_bool($this->value) => $this->value ? 'TRUE' : 'FALSE',
            is_float($this->value) => self::plain($this->value),
            default => trim(preg_replace('~[\s\x{00A0}\x{202F}]+~u', ' ', (string) $this->value)),
        };
    }

    /** What a person would recognise on the reconciliation page: dates as dates, everything else as text. */
    public function shown(): string
    {
        if ($this->isDate && $this->isNumber() && ($d = Values::fromSerial((float) $this->value, $this->date1904))) {
            return $d->format(fmod((float) $this->value, 1.0) > 0 ? 'Y-m-d H:i' : 'Y-m-d');
        }

        return $this->text();
    }

    public static function plain(float $n): string
    {
        // 15 digits is all Excel keeps; more would print binary noise such as 0.30000000000000004.
        $s = sprintf('%.15G', $n);
        if (! str_contains($s, 'E')) {
            return $s;
        }

        return rtrim(rtrim(number_format($n, 10, '.', ''), '0'), '.');
    }
}
