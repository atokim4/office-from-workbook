<?php

namespace App\Import;

/** The result of reading one cell for one field: a value, nothing, or a question. */
final class Reading
{
    private function __construct(
        public readonly string $kind,
        public readonly string|int|null $value = null,
        public readonly string $why = '',
        /** Questions with the same key are answered once for all rows. */
        public readonly ?string $key = null,
        /** @var array<string, string> answer => what it means */
        public readonly array $options = [],
        public readonly ?string $note = null,
    ) {}

    public static function ok(string|int $value, ?string $note = null): self
    {
        return new self('ok', $value, note: $note);
    }

    public static function blank(): self
    {
        return new self('blank');
    }

    public static function ask(string $why, ?string $key = null, array $options = []): self
    {
        return new self('ask', null, $why, $key, $options);
    }

    public function asks(): bool
    {
        return $this->kind === 'ask';
    }
}
