<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/** Compares a finished import, as it stands in the database, with an answer key. Knows nothing about the import code. */
final class KeyCheck
{
    private const array TABLES = ['customers' => 'customers', 'staff' => 'staff', 'jobs' => 'work_jobs', 'quotes' => 'quotes', 'hours' => 'hours', 'invoices' => 'invoices'];

    /** @return list<string> differences, empty when all is right */
    public static function run(int $importId, array $key): array
    {
        $wrong = [];
        $rows = DB::table('import_rows')->where('import_id', $importId)->get();
        $seen = [];
        foreach ($key['rows'] as $want) {
            $place = "{$want['sheet']} row {$want['row']}";
            $kind = $want['values']['table'] ?? null;
            $got = $rows->first(fn ($r) => $r->sheet === $want['sheet'] && (int) $r->row === $want['row'] && (! $kind || $r->kind === $kind));
            if (! $got) {
                $wrong[] = "$place: LOST, not among the source rows";

                continue;
            }
            $seen[$got->id] = true;
            $asks = json_decode($got->asks, true);
            if ($got->status !== $want['ends']) {
                $wrong[] = "$place: should be {$want['ends']}, is {$got->status} (".implode('; ', array_column($asks, 'why')).$got->because.')';

                continue;
            }
            if ($want['ends'] === 'needs_you' && ! array_any($asks, fn ($a) => str_contains($a['why'], $want['why']))) {
                $wrong[] = "$place: asks for another reason: ".implode('; ', array_column($asks, 'why'));
            }
            if ($want['ends'] === 'merged') {
                $record = DB::table($got->record_table)->find($got->record_id);
                if ("{$record->source_sheet} row {$record->source_row}" !== $want['into']) {
                    $wrong[] = "$place: merged into {$record->source_sheet} row {$record->source_row}, should be {$want['into']}";
                }
            }
            if ($want['ends'] === 'imported') {
                $record = self::record($got->kind, (int) $got->record_id);
                foreach ($want['values'] as $field => $value) {
                    if ($field !== 'table' && ($record[$field] ?? null) !== $value) {
                        $wrong[] = "$place: $field is ".json_encode($record[$field] ?? null).', should be '.json_encode($value);
                    }
                }
                if ($record['source_sheet'] !== $want['sheet'] || (int) $record['source_row'] !== $want['row']) {
                    $wrong[] = "$place: the record says it came from {$record['source_sheet']} row {$record['source_row']}";
                }
            }
        }
        foreach ($rows as $r) {
            if (! isset($seen[$r->id])) {
                $wrong[] = "{$r->sheet} row {$r->row}: a source row the key doesn't have";
            }
        }
        $listed = DB::table('import_listed')->where('import_id', $importId)->get();
        foreach ($key['listed'] as $want) {
            if (! $listed->contains(fn ($l) => $l->kind === $want['kind'] && $l->sheet === $want['sheet'] && str_contains($l->text, $want['text']) && ($want['row'] === null || (int) $l->row === $want['row']))) {
                $wrong[] = "{$want['sheet']}: \"{$want['text']}\" is not listed as {$want['kind']}";
            }
        }
        $money = [];
        foreach (json_decode(DB::table('imports')->where('id', $importId)->value('money'), true) as $m) {
            $money["{$m['sheet']}|{$m['field']}"] = ($money["{$m['sheet']}|{$m['field']}"] ?? 0) + $m['source'];
            if ($m['source'] !== $m['imported'] + $m['merged'] + $m['needs_you'] + $m['left_out']) {
                $wrong[] = "{$m['sheet']} {$m['field']}: the money line doesn't add up";
            }
        }
        foreach ($key['money'] as $line => $pence) {
            if (($money[$line] ?? null) !== $pence) {
                $wrong[] = "$line: ".json_encode($money[$line] ?? null)." pence, should be $pence";
            }
        }

        return $wrong;
    }

    private static function record(string $kind, int $id): array
    {
        $r = (array) DB::table(self::TABLES[$kind])->find($id);
        $r['customer'] = isset($r['customer_id']) ? DB::table('customers')->where('id', $r['customer_id'])->value('name') : null;
        $r['worker'] = isset($r['staff_id']) ? DB::table('staff')->where('id', $r['staff_id'])->value('name') : null;
        $r['job'] = isset($r['job_id']) ? DB::table('work_jobs')->where('id', $r['job_id'])->value('number') : null;
        $r['extra'] = $r['extra'] ? json_decode($r['extra'], true) : null;

        return $r;
    }
}
