<?php

namespace App\Office;

use Illuminate\Support\Facades\DB;

/** New customers, quotes and jobs, and the step from an accepted quote to a job. */
final class Work
{
    /** @param array<string, mixed> $values */
    public function customer(array $values, int $userId): int
    {
        return $this->add('customers', $values, $userId);
    }

    /** @param array<string, mixed> $values */
    public function job(array $values, int $userId): int
    {
        return DB::transaction(fn () => $this->add('work_jobs', ['status' => 'booked', ...$values, 'number' => Numbers::take('job', 'work_jobs')], $userId));
    }

    /** @param array{customer_id:int, title:string, net:int, vat_rate:int, notes?:?string} $values */
    public function quote(array $values, int $userId): int
    {
        $sums = Totals::of([['net' => $values['net'], 'vat_rate' => $values['vat_rate']]]);
        unset($values['vat_rate']);

        return DB::transaction(fn () => $this->add('quotes', [...$values, ...$sums, 'status' => 'draft', 'quoted_on' => today()->toDateString(), 'number' => Numbers::take('quote', 'quotes')], $userId));
    }

    /** Makes the job for a quote and marks the quote accepted. A second request gets the same job. */
    public function accept(int $quoteId, int $userId): int
    {
        return DB::transaction(function () use ($quoteId, $userId) {
            $q = DB::table('quotes')->where('id', $quoteId)->lockForUpdate()->first() ?? throw new Refused('There is no such quote.', 404);
            if ($q->job_id !== null) {
                return (int) $q->job_id;
            }
            if ($q->status === 'declined') {
                throw new Refused('This quote was declined. Change its status first.');
            }
            // An old quote may only have a total with VAT; the job keeps saying which of the two it is.
            [$price, $basis] = $q->net !== null ? [$q->net, 'net'] : ($q->gross !== null ? [$q->gross, 'gross'] : [null, 'unstated']);
            $job = $this->job(['customer_id' => $q->customer_id, 'title' => $q->title, 'price' => $price, 'price_basis' => $basis], $userId);
            Records::edit('quotes', $quoteId, (int) $q->version, ['status' => 'accepted', 'job_id' => $job], $userId);

            return $job;
        }, 5);
    }

    /** @param array<string, mixed> $values */
    private function add(string $table, array $values, int $userId): int
    {
        return DB::transaction(function () use ($table, $values, $userId) {
            $id = DB::table($table)->insertGetId([...$values, 'created_at' => now(), 'updated_at' => now()]);
            Records::remember($table, $id, 'added', null, $values, $userId);

            return $id;
        });
    }
}
