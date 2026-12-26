<?php

namespace App\Office;

use Illuminate\Support\Facades\DB;

/** The only way to change a record after it exists: checks the version, keeps the history. */
final class Records
{
    /** What may still change on an issued or imported invoice. */
    private const array AFTER_ISSUE = ['status', 'paid_on', 'notes'];

    /** @param array<string, mixed> $changes */
    public static function edit(string $table, int $id, int $version, array $changes, ?int $userId): void
    {
        DB::transaction(function () use ($table, $id, $version, $changes, $userId) {
            $old = (array) (DB::table($table)->where('id', $id)->lockForUpdate()->first() ?? throw new Refused('This record no longer exists.'));
            if ((int) $old['version'] !== $version) {
                throw new Refused('Someone else changed this record while you had it open. Look at it again first.');
            }
            $locked = $table === 'invoices' && ($old['locked_at'] !== null || $old['import_id'] !== null);
            if ($locked && array_diff(array_keys($changes), self::AFTER_ISSUE)) {
                throw new Refused('An issued invoice can\'t be changed. Make a credit note instead.');
            }
            // Paid or sent only makes sense for an invoice that went out.
            if ($table === 'invoices' && isset($changes['status']) && ($old['number'] === null || $old['type'] === 'credit')) {
                throw new Refused($old['number'] === null ? 'This is still a draft. Issue it first.' : 'A credit note has no payment status.');
            }
            $changes = array_filter($changes, fn ($v, $k) => $v !== $old[$k], ARRAY_FILTER_USE_BOTH);
            if (! $changes) {
                return;
            }
            DB::table($table)->where('id', $id)->update([...$changes, 'version' => $version + 1, 'updated_at' => now()]);
            self::remember($table, $id, 'edited', array_intersect_key($old, $changes), $changes, $userId);
        });
    }

    public static function remember(string $table, int $id, string $action, ?array $before, ?array $after, ?int $userId): void
    {
        $json = fn (?array $v) => $v === null ? null : json_encode($v, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        DB::table('history')->insert(['record_table' => $table, 'record_id' => $id, 'action' => $action, 'before' => $json($before), 'after' => $json($after), 'user_id' => $userId, 'at' => now()]);
    }
}
