<?php

namespace App\Office;

/**
 * Invoice sums in whole pence. Each line's net is rounded to the penny, half up. VAT is worked out once per VAT rate on
 * the sum of its lines, half up, and not line by line, so the printed VAT is always the rate times the printed net.
 */
final class Totals
{
    public const array RATES = [2000, 500, 0];

    public static function line(int $thousandths, int $unitPence): int
    {
        return intdiv($thousandths * $unitPence + 500, 1000);
    }

    /**
     * @param  iterable<array{net:int, vat_rate:int}>  $lines
     * @return array{net:int, vat:int, gross:int}
     */
    public static function of(iterable $lines): array
    {
        $byRate = [];
        foreach ($lines as $l) {
            $byRate[$l['vat_rate']] = ($byRate[$l['vat_rate']] ?? 0) + $l['net'];
        }
        $net = array_sum($byRate);
        $vat = 0;
        foreach ($byRate as $rate => $sum) {
            $vat += intdiv($sum * $rate + 5000, 10000);
        }

        return ['net' => $net, 'vat' => $vat, 'gross' => $net + $vat];
    }
}
