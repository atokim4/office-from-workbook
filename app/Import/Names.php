<?php

namespace App\Import;

/** Same name, close name, or a different one (RULES 4). */
final class Names
{
    private const array SHORT = ['limited' => 'ltd', 'company' => 'co', 'saint' => 'st', 'street' => 'st', 'incorporated' => 'inc'];

    private const array LEGAL = ['ltd', 'llp', 'plc', 'inc', 'co'];

    private const array TITLES = ['mr', 'mrs', 'ms', 'miss', 'dr', 'the', 'prof', 'sir', 'rev'];

    /** Two names with the same key are the same name. */
    public static function key(string $name): string
    {
        return implode(' ', self::words($name));
    }

    /** @return list<string> */
    private static function words(string $name): array
    {
        // The same few hundred names are compared again for every row.
        static $known = [];
        if (isset($known[$name])) {
            return $known[$name];
        }
        $n = mb_strtolower(str_replace(['&', '+'], ' and ', $name));
        $n = preg_replace("~['’`]~u", '', $n);
        // L.T.D. and J.B. lose their dots before the rest of the punctuation becomes a space.
        $n = preg_replace('~(?<=\b\p{L})\.(?=\p{L}\b)~u', '', $n);
        $words = preg_split('~[^\p{L}\p{N}]+~u', $n, flags: PREG_SPLIT_NO_EMPTY);

        return $known[$name] = array_map(fn ($w) => self::SHORT[$w] ?? $w, $words);
    }

    public static function close(string $a, string $b): bool
    {
        [[$x, $dx, $jx], [$y, $dy, $jy]] = [self::core($a), self::core($b)];
        if (! $x || ! $y) {
            return false;
        }
        if ($dx && $dy && $dx !== $dy) {
            return false;
        }
        if ($jx === $jy || ! array_diff($x, $y) || ! array_diff($y, $x)) {
            return true;
        }
        if (count($x) === count($y) ? array_all($x, fn ($w, $i) => self::slip($w, $y[$i])) : self::slip($jx, $jy)) {
            return true;
        }

        return self::initials($x, $y) || self::initials($y, $x);
    }

    /** @return array{0: list<string>, 1: list<string>, 2: string} the words that count, those with numbers in them, all in one */
    private static function core(string $name): array
    {
        static $known = [];

        if (! isset($known[$name])) {
            $words = array_values(array_diff(self::words($name), self::LEGAL, self::TITLES, ['and']));
            $known[$name] = [$words, array_values(array_filter($words, fn ($w) => preg_match('~\d~', $w))), implode('', $words)];
        }

        return $known[$name];
    }

    /** "J Smith" or "JB Smith" against "John Smith". */
    private static function initials(array $short, array $long): bool
    {
        return count($short) > 1 && count($long) > 1 && end($short) === end($long)
            && strlen($short[0]) <= 2 && $short[0][0] === $long[0][0];
    }

    /** Could one word be a slip of the other? One letter, two swapped letters, or two letters in a long word. */
    private static function slip(string $a, string $b): bool
    {
        static $ascii = [];
        $a = $ascii[$a] ??= \Illuminate\Support\Str::ascii($a);
        $b = $ascii[$b] ??= \Illuminate\Support\Str::ascii($b);
        if ($a === $b) {
            return true;
        }
        if (abs(strlen($a) - strlen($b)) > 2) {
            return false; // each letter more is one difference more
        }
        $length = max(strlen($a), strlen($b));
        $distance = levenshtein($a, $b);
        if ($length < 4) {
            return false;
        }
        if ($distance <= ($length >= 9 ? 2 : 1)) {
            return true;
        }

        return $distance === 2 && strlen($a) === strlen($b) && array_any(range(0, $length - 2),
            fn ($i) => substr($a, 0, $i).$a[$i + 1].$a[$i].substr($a, $i + 2) === $b);
    }

    public static function postcode(string $p): string
    {
        return strtoupper(preg_replace('~\s+~', '', $p));
    }
}
