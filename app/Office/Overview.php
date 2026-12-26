<?php

namespace App\Office;

use Illuminate\Support\Facades\DB;

/** The office's first page: what is on this week, what is owed, what still waits for an answer. */
final class Overview
{
    /** Statuses of an invoice that nobody has paid yet. */
    private const array OWED = ['issued', 'sent', 'unpaid'];

    public static function of(Access $access, bool $isOwner): array
    {
        $access->office();
        $today = today()->toDateString();
        $owed = fn () => $access->see('invoices')->whereIn('invoices.status', self::OWED)->where('invoices.type', 'invoice')->whereNotNull('invoices.number')
            ->whereNotExists(fn ($q) => $q->from('invoices as c')->whereColumn('c.credits_id', 'invoices.id'));
        $jobs = fn () => $access->see('work_jobs');

        return [
            'today' => $today,
            'on_now' => Labels::add($jobs()->where('status', 'in progress')->orderBy('starts_on')->limit(30)->get()),
            'next_up' => Labels::add($jobs()->where('status', 'booked')->orderByRaw('starts_on is null')->orderBy('starts_on')->limit(12)->get()),
            'to_invoice' => Labels::add($jobs()->where('status', 'done')->whereNotExists(fn ($q) => $q->from('invoices')->whereColumn('invoices.job_id', 'work_jobs.id'))->orderBy('ends_on')->limit(30)->get()),
            'owed' => ['count' => $owed()->count(), 'gross' => (int) $owed()->sum('gross'), 'unknown' => $owed()->whereNull('gross')->count()],
            // An old invoice without a due date is never called overdue: the workbook didn't say.
            'overdue' => Labels::add($owed()->where('due_on', '<', $today)->orderBy('due_on')->limit(30)->get()),
            'overdue_gross' => (int) $owed()->where('due_on', '<', $today)->sum('gross'),
            'drafts' => $access->see('invoices')->whereNull('number')->count(),
            'waiting' => $isOwner ? DB::table('import_rows')->join('imports', 'imports.id', '=', 'import_rows.import_id')->where('imports.state', 'done')
                ->where('import_rows.status', 'needs_you')->groupBy('imports.id', 'imports.file_name')->get(['imports.id', 'imports.file_name', DB::raw('count(*) as total')]) : [],
        ];
    }
}
