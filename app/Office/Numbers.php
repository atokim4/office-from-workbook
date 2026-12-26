<?php

namespace App\Office;

use Illuminate\Support\Facades\DB;

/** The next number of a series. Only inside a transaction: the series row stays locked until the number is stored. */
final class Numbers
{
    public static function take(string $series, string $table): string
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('A number can only be taken inside a transaction.');
        }
        $s = DB::table('number_series')->where('name', $series)->lockForUpdate()->first();
        $next = $s->next;
        // The old workbook may already have used numbers that look like ours.
        do {
            $number = $s->prefix.str_pad((string) $next++, 4, '0', STR_PAD_LEFT);
        } while (DB::table($table)->where('number', $number)->exists());
        DB::table('number_series')->where('name', $series)->update(['next' => $next]);

        return $number;
    }
}
