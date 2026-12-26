<?php

namespace App\Office;

use Illuminate\Support\Facades\DB;

/** Draft, issue, credit. A number is taken only while issuing, in the same transaction, so none is skipped or used twice. */
final class Invoicing
{
    /** @param list<array{description:string, quantity:int, unit_price:int, vat_rate:int}> $lines quantity in thousandths, price in pence */
    public function draft(int $customerId, ?int $jobId, array $lines, ?int $userId = null): int
    {
        $lines = $this->priced($lines);

        return DB::transaction(function () use ($customerId, $jobId, $lines, $userId) {
            if ($jobId !== null && (int) DB::table('work_jobs')->where('id', $jobId)->value('customer_id') !== $customerId) {
                throw new Refused('This job belongs to another customer.');
            }
            $id = DB::table('invoices')->insertGetId(['customer_id' => $customerId, 'job_id' => $jobId, 'status' => 'draft', ...Totals::of($lines), 'created_at' => now(), 'updated_at' => now()]);
            $this->store($id, $lines);
            Records::remember('invoices', $id, 'drafted', null, Totals::of($lines), $userId);

            return $id;
        });
    }

    /** Replaces the lines of a draft. */
    public function redraft(int $id, int $version, array $lines, ?int $userId = null): void
    {
        $lines = $this->priced($lines);
        DB::transaction(function () use ($id, $version, $lines, $userId) {
            $old = $this->lockedDraft($id);
            if ((int) $old->version !== $version) {
                throw new Refused('Someone else changed this draft while you had it open. Look at it again first.');
            }
            DB::table('invoice_lines')->where('invoice_id', $id)->delete();
            $this->store($id, $lines);
            DB::table('invoices')->where('id', $id)->update([...Totals::of($lines), 'version' => $version + 1, 'updated_at' => now()]);
            Records::remember('invoices', $id, 'redrafted', ['net' => $old->net, 'vat' => $old->vat, 'gross' => $old->gross], Totals::of($lines), $userId);
        });
    }

    /** Only a draft: it never had a number, so nothing goes missing from the series. */
    public function discard(int $id, ?int $userId = null): void
    {
        DB::transaction(function () use ($id, $userId) {
            $old = $this->lockedDraft($id);
            DB::table('invoices')->where('id', $id)->delete();
            Records::remember('invoices', $id, 'discarded', (array) $old, null, $userId);
        });
    }

    private function lockedDraft(int $id): object
    {
        $invoice = DB::table('invoices')->where('id', $id)->lockForUpdate()->first() ?? throw new Refused('There is no such invoice.', 404);

        return $invoice->number === null ? $invoice : throw new Refused('An issued invoice can\'t be changed. Make a credit note instead.');
    }

    private function priced(array $lines): array
    {
        if (! $lines) {
            throw new Refused('An invoice needs at least one line.');
        }
        foreach ($lines as &$l) {
            if (! in_array($l['vat_rate'], Totals::RATES, true) || $l['quantity'] < 1 || $l['unit_price'] < 0 || trim($l['description']) === '') {
                throw new Refused('A line needs a description, a quantity, a price and a VAT rate of 20, 5 or 0%.');
            }
            $l['net'] = Totals::line($l['quantity'], $l['unit_price']);
        }

        return $lines;
    }

    private function store(int $id, array $lines): void
    {
        DB::table('invoice_lines')->insert(array_map(fn ($l) => ['invoice_id' => $id, ...array_intersect_key($l, array_flip(['description', 'quantity', 'unit_price', 'vat_rate', 'net']))], $lines));
    }

    /** Returns the number. Issuing an invoice that already has one returns the same number. */
    public function issue(int $id, ?int $userId = null): string
    {
        return DB::transaction(function () use ($id, $userId) {
            $invoice = DB::table('invoices')->where('id', $id)->lockForUpdate()->first() ?? throw new Refused('There is no such invoice.');
            if ($invoice->number !== null) {
                return $invoice->number;
            }
            // Locked before the number series, so that two invoices of one job can't wait for each other.
            $job = $invoice->job_id === null ? null : DB::table('work_jobs')->where('id', $invoice->job_id)->lockForUpdate()->first();
            if ($job?->status === 'done') {
                Records::edit('work_jobs', (int) $job->id, (int) $job->version, ['status' => 'invoiced'], $userId);
            }

            return $this->number($invoice, $userId);
        }, 5);
    }

    /** A credit note for the whole invoice. A second request gets the first credit note's number. */
    public function credit(int $id, ?int $userId = null): string
    {
        return DB::transaction(function () use ($id, $userId) {
            $invoice = DB::table('invoices')->where('id', $id)->lockForUpdate()->first() ?? throw new Refused('There is no such invoice.');
            if ($invoice->number === null || $invoice->type !== 'invoice') {
                throw new Refused('Only an issued invoice can be credited.');
            }
            if ($earlier = DB::table('invoices')->where('credits_id', $id)->value('number')) {
                return $earlier;
            }
            $note = DB::table('invoices')->insertGetId(['type' => 'credit', 'credits_id' => $id, 'customer_id' => $invoice->customer_id, 'job_id' => $invoice->job_id,
                'net' => $invoice->net, 'vat' => $invoice->vat, 'gross' => $invoice->gross, 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
            foreach (DB::table('invoice_lines')->where('invoice_id', $id)->get() as $l) {
                DB::table('invoice_lines')->insert(['invoice_id' => $note, 'id' => null] + (array) $l);
            }

            return $this->number(DB::table('invoices')->find($note), $userId);
        }, 5);
    }

    private function number(object $invoice, ?int $userId): string
    {
        $number = Numbers::take($invoice->type, 'invoices');
        DB::table('invoices')->where('id', $invoice->id)->update(['number' => $number, 'status' => 'issued', 'issued_on' => today()->toDateString(),
            'due_on' => $invoice->type === 'invoice' ? today()->addDays(30)->toDateString() : null, 'locked_at' => now(), 'version' => $invoice->version + 1, 'updated_at' => now()]);
        Records::remember('invoices', (int) $invoice->id, 'issued', null, ['number' => $number], $userId);

        return $number;
    }
}
