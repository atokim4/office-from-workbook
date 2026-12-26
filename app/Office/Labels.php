<?php

namespace App\Office;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Names for the records a row points to. Only for rows a person may already see: a name there is part of the row. */
final class Labels
{
    /** label => [column that points, table, column with the name] */
    public const array LINKS = ['customer' => ['customer_id', 'customers', 'name'], 'worker' => ['staff_id', 'staff', 'name'], 'job' => ['job_id', 'work_jobs', 'number']];

    /**
     * Adds customer, worker and job to each row that has the matching id.
     *
     * @template T of Collection<int, object>
     *
     * @param  T  $rows
     * @return T
     */
    public static function add(Collection $rows): Collection
    {
        foreach (self::LINKS as $label => [$column, $table, $name]) {
            $names = [];
            foreach ($rows->pluck($column)->filter()->unique()->chunk(1000) as $ids) {
                $names += DB::table($table)->whereIn('id', $ids)->pluck($name, 'id')->all();
            }
            foreach ($rows as $r) {
                if (property_exists($r, $column)) {
                    $r->$label = $names[$r->$column] ?? null;
                }
            }
        }

        return $rows;
    }
}
