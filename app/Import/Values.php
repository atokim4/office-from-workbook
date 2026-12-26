<?php

namespace App\Import;

use DateTimeImmutable;

/** Reads one cell as a date, an amount, a duration and so on (RULES 3). Ambiguous means ask, never guess. */
final class Values
{
    public const int FIRST_YEAR = 2015;

    private const array MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];

    private const array FULL_MONTHS = ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];

    public static function lastYear(): int
    {
        return (int) date('Y') + 2;
    }

    public static function fromSerial(float $serial, bool $is1904): ?DateTimeImmutable
    {
        // Day numbers under 61 fall before 1 March 1900, where Excel counts a 29 February that never existed.
        if ($serial < ($is1904 ? 0 : 61) || $serial > 2_958_465) {
            return null;
        }
        $seconds = (int) round(fmod($serial, 1.0) * 86400);

        return (new DateTimeImmutable($is1904 ? '1904-01-01' : '1899-12-30', new \DateTimeZone('UTC')))
            ->modify('+'.((int) floor($serial)).' days')->modify("+$seconds seconds");
    }

    private static function day(int $y, int $m, int $d): ?string
    {
        return checkdate($m, $d, $y) && $y >= self::FIRST_YEAR && $y <= self::lastYear() ? sprintf('%04d-%02d-%02d', $y, $m, $d) : null;
    }

    /**
     * @param  ?string  $order  'dmy' or 'mdy' when the heading or a person has said so
     * @param  ?string  $real  what to do with real date cells: null = as they are, 'ask' = suspicious column, 'keep' or 'swap' = answered
     */
    public static function date(Cell $c, string $column, ?string $order = null, ?string $real = null): Reading
    {
        if ($c->isNumber()) {
            $n = (float) $c->value;
            if (! $c->isDate && fmod($n, 1.0) === 0.0 && preg_match('~^(20\d\d)(\d\d)(\d\d)$~', $c->text(), $m)) {
                $day = self::day((int) $m[1], (int) $m[2], (int) $m[3]);

                return $day ? Reading::ok($day) : Reading::ask("{$c->text()} is not a possible date");
            }
            $d = self::fromSerial($n, $c->date1904);
            $day = $d ? self::day((int) $d->format('Y'), (int) $d->format('n'), (int) $d->format('j')) : null;
            if (! $day) {
                return Reading::ask("{$c->shown()} is not a likely date");
            }
            $note = fmod($n, 1.0) > 0 ? "time of day left out ({$d->format('H:i')})" : null;
            if (! $c->isDate) {
                return Reading::ok($day, trim("Excel day number {$c->text()} read as a date; ".$note, '; '));
            }
            [$y, $m, $dd] = array_map(intval(...), explode('-', $day));
            if ($real !== null && $real !== 'keep' && $dd <= 12 && $dd !== $m) {
                $other = sprintf('%04d-%02d-%02d', $y, $dd, $m);

                return $real === 'swap' ? Reading::ok($other, "day and month turned back round (the file has $day)")
                    : Reading::ask("Excel may have swapped day and month in this column: $day or $other?", "swapped|$column",
                        ['keep' => "the dates are right as they are ($day)", 'swap' => "swap day and month ($other)"]);
            }

            return Reading::ok($day, $note);
        }

        $t = $c->text();
        $time = '(?:[ T]\d{1,2}:\d\d(?::\d\d(?:\.\d+)?)?Z?)?';
        $note = preg_match('~\d(?:[ T])(\d{1,2}:\d\d)~', $t, $tm) && ! preg_match('~^0?0:00~', $tm[1]) ? "time of day left out ($tm[1])" : null;
        if (preg_match("~^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})$time$~", $t, $m)) {
            return self::certain(self::day((int) $m[1], (int) $m[2], (int) $m[3]), $t, $note);
        }
        $weekday = '(?:(?:mon|tues?|wed(?:nes)?|thu(?:rs?)?|fri|sat(?:ur)?|sun)(?:day)?\.?,? )?';
        if (preg_match("~^$weekday(\d{1,2})(?:st|nd|rd|th)?(?: of)?[ -/.]?([a-z]{3,9})\.?,?[ -/.]?'?(\d{4}|\d\d)$time$~i", $t, $m)) {
            [$d, $month, $y] = [$m[1], $m[2], $m[3]];
        } elseif (preg_match("~^$weekday([a-z]{3,9})\.? (\d{1,2})(?:st|nd|rd|th)?,? '?(\d{4}|\d\d)$time$~i", $t, $m)) {
            [$month, $d, $y] = [$m[1], $m[2], $m[3]];
        }
        if (isset($month)) {
            $month = strtolower($month);
            $number = in_array($month, self::FULL_MONTHS, true) || strlen($month) === 3 || $month === 'sept' ? (self::MONTHS[substr($month, 0, 3)] ?? 0) : 0;

            return self::certain($number ? self::day(self::year($y), $number, (int) $d) : null, $t, $note);
        }
        if (! preg_match("~^(\d{1,2})([-/. ])(\d{1,2})\\2(\d{4}|\d\d)$time$~", $t, $m)) {
            return Reading::ask("\"$t\" can't be read as a date");
        }
        [$a, $b, $y] = [(int) $m[1], (int) $m[3], self::year($m[4])];
        $dmy = self::day($y, $b, $a);
        $mdy = self::day($y, $a, $b);
        if (strlen($m[4]) === 2 && in_array($m[2], ['-', '.'], true)) {
            $ymd = self::day(2000 + $a, $b, (int) $m[4]);
            if ($ymd && ($dmy || $mdy) && $ymd !== ($dmy ?? $mdy) && $order === null) {
                return Reading::ask("\"$t\" can be ".($dmy ?? $mdy)." or $ymd");
            }
        }
        if ($order !== null) {
            $picked = $order === 'dmy' ? $dmy : $mdy;

            return $picked ? Reading::ok($picked, $note) : Reading::ask("\"$t\" doesn't fit the order the rest of this column has");
        }
        if ($dmy && $mdy && $dmy !== $mdy) {
            return Reading::ask("\"$t\" can be $dmy or $mdy", "order|$column", ['dmy' => "day first ($dmy)", 'mdy' => "month first ($mdy)"]);
        }

        return self::certain($dmy ?? $mdy, $t, $note);
    }

    /** True for text such as 25/04/2026 that only works with the day first. */
    public static function onlyDayFirst(Cell $c): bool
    {
        return is_string($c->value) && preg_match('~^(\d{1,2})[-/. ](\d{1,2})[-/. ](\d{4}|\d\d)\b~', $c->text(), $m)
            && (int) $m[1] > 12 && (int) $m[1] <= 31 && (int) $m[2] <= 12;
    }

    private static function year(string $y): int
    {
        return strlen($y) === 2 ? 2000 + (int) $y : (int) $y;
    }

    private static function certain(?string $day, string $text, ?string $note): Reading
    {
        return $day ? Reading::ok($day, $note) : Reading::ask("\"$text\" is not a possible or likely date");
    }

    /** Whole pence. */
    public static function money(Cell $c): Reading
    {
        $format = preg_replace('~\[\$£[^\]]*\]|"£"|\\\\£~u', '£', $c->format);
        if (preg_match('~[$€¥]|\b(USD|EUR)\b~u', preg_replace('~\[\$-[^\]]*\]~', '', $format))) {
            return Reading::ask("{$c->shown()} is formatted in another currency");
        }
        if ($c->isNumber()) {
            if (str_contains($c->format, '%')) {
                return Reading::ask("{$c->text()} is formatted as a percentage");
            }
            if ($c->isDate) {
                return Reading::ask("{$c->shown()} is formatted as a date, not an amount");
            }
            if ($c->value < 0) {
                return Reading::ask("{$c->text()} is negative: a refund, a credit or a typing mistake?");
            }

            return self::pence($c->text(), (bool) preg_match('~0\.00(?!0)~', $c->format));
        }
        $t = preg_replace('~^(?:£|GBP)\s*|\s*(?:£|GBP)$~iu', '', $c->text(), count: $signs);
        if ($signs > 1 || ! preg_match('~^(?:\d+|\d{1,3}(?:,\d{3})+)(?:\.\d{1,2})?$~', $t)) {
            return Reading::ask("\"{$c->text()}\" can't be read as one amount in pounds");
        }

        return self::pence(str_replace(',', '', $t), false);
    }

    private static function pence(string $decimal, bool $showsTwo): Reading
    {
        if (! preg_match('~^(\d+)(?:\.(\d+))?$~', $decimal, $m) || strlen($m[1]) > 9) {
            return Reading::ask("$decimal is not a likely amount");
        }
        $decimals = str_pad($m[2] ?? '', 3, '0');
        $pence = (int) $m[1] * 100 + (int) substr($decimals, 0, 2);
        $rest = rtrim(substr($decimals, 2), '0');
        if ($rest === '') {
            return Reading::ok($pence);
        }
        if (! $showsTwo) {
            return Reading::ask("$decimal has parts of a penny");
        }

        return Reading::ok($pence + ($rest[0] >= '5' ? 1 : 0), "rounded to the penny as the cell shows it (the file has $decimal)");
    }

    /** Whole seconds, so that 7.33 hours and 7 h 20 min are both exact. */
    public static function hours(Cell $c): Reading
    {
        $t = $c->text();
        if ($c->isNumber()) {
            $isTime = $c->isDate && ! preg_match('~[dy]~i', preg_replace('~"[^"]*"|\[[^\]]*\]~', '', $c->format));
            if ($c->isDate && ! $isTime) {
                return Reading::ask("{$c->shown()} is a date, not a number of hours");
            }
            $seconds = (float) $c->value * ($isTime ? 86400 : 3600);
        } elseif (preg_match('~^(\d{1,2}(?:\.\d{1,2})?)\s*(?:h|hr|hrs|hour|hours)?\.?$~i', $t, $m)) {
            $seconds = (float) $m[1] * 3600;
        } elseif (preg_match('~^(\d{1,2})\s*(?::|h|hr|hrs)\s*([0-5]\d)\s*(?:m|min|mins)?$~i', $t, $m)) {
            $seconds = (int) $m[1] * 3600 + (int) $m[2] * 60;
        } else {
            return Reading::ask("\"$t\" can't be read as hours");
        }
        $whole = (int) round($seconds);
        if (abs($seconds - $whole) > 0.01) {
            return Reading::ask("$t hours is not a whole number of seconds");
        }

        return $whole >= 900 && $whole <= 16 * 3600 ? Reading::ok($whole) : Reading::ask("$t is not a likely working time for one day");
    }

    public static function phone(Cell $c): Reading
    {
        $t = $c->text();
        $digits = preg_replace('~[\s().\-]~', '', str_replace('(0)', '', $t));
        if (preg_match('~^(?:\+|00)44(\d{9,10})$~', $digits, $m)) {
            return Reading::ok('0'.ltrim($m[1], '0'));
        }
        if (preg_match('~^0\d{10}$~', $digits)) {
            return Reading::ok($digits);
        }
        if (preg_match('~^[12378]\d{9}$~', $digits)) {
            return Reading::ok('0'.$digits, "put back the leading 0 of $t");
        }
        if (preg_match('~^\+[1-9]\d{6,14}$~', $digits)) {
            return Reading::ok($digits);
        }

        return Reading::ask("\"$t\" is not one complete phone number");
    }

    public static function email(Cell $c): Reading
    {
        $t = strtolower($c->text());

        return filter_var($t, FILTER_VALIDATE_EMAIL) ? Reading::ok($t) : Reading::ask("\"{$c->text()}\" is not one email address");
    }

    /** Job, quote and invoice numbers. */
    public static function number(Cell $c): Reading
    {
        $t = $c->text();
        if ($c->isDate) {
            return Reading::ask("{$c->shown()} is a date: Excel may have turned the number into one");
        }
        if ($c->isNumber()) {
            if ($c->value < 0 || ! ctype_digit($t)) {
                return Reading::ask("$t is not a likely number");
            }
            if (preg_match('~^0{2,}$~', $c->format)) {
                $t = str_pad($t, strlen($c->format), '0', STR_PAD_LEFT);
            }
        }
        $t = strtoupper(str_replace(' ', '', $t));

        return strlen($t) <= 40 && preg_match('~\d~', $t) ? Reading::ok($t) : Reading::ask("\"{$c->text()}\" is not a likely number");
    }

    public const array STATUS = [
        'jobs' => ['quoted' => 'quoted', 'booked' => 'booked', 'scheduled' => 'booked', 'in progress' => 'in progress', 'started' => 'in progress', 'ongoing' => 'in progress', 'done' => 'done', 'complete' => 'done', 'completed' => 'done', 'finished' => 'done', 'invoiced' => 'invoiced', 'cancelled' => 'cancelled', 'canceled' => 'cancelled'],
        'quotes' => ['draft' => 'draft', 'sent' => 'sent', 'accepted' => 'accepted', 'won' => 'accepted', 'declined' => 'declined', 'lost' => 'declined', 'rejected' => 'declined'],
        'invoices' => ['draft' => 'draft', 'sent' => 'sent', 'issued' => 'issued', 'unpaid' => 'unpaid', 'outstanding' => 'unpaid', 'overdue' => 'unpaid', 'no' => 'unpaid', 'paid' => 'paid', 'yes' => 'paid', 'void' => 'void', 'cancelled' => 'void', 'canceled' => 'void'],
    ];

    public static function status(Cell $c, string $table, array $answers): Reading
    {
        $word = strtolower(trim(str_replace(['-', '_'], ' ', $c->text())));
        $word = ['true' => 'yes', 'false' => 'no', 'y' => 'yes', 'n' => 'no'][$word] ?? $word;
        $known = self::STATUS[$table][$word] ?? null;
        $key = "status|$table|$word";
        $known ??= in_array($answers[$key] ?? null, self::STATUS[$table], true) ? $answers[$key] : null;
        $choices = array_values(array_unique(self::STATUS[$table]));

        return $known ? Reading::ok($known) : Reading::ask("the status \"{$c->text()}\" is not one the app knows", $key, array_combine($choices, $choices));
    }
}
