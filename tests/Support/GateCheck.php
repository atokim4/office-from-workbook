<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * The four numbers of the sealed gate, from the database after an import and a key whose author never saw the code.
 * It therefore needs no wording of the app: only where a row ends and what its record holds.
 */
final class GateCheck
{
    private const array TABLES = ['customers' => 'customers', 'staff' => 'staff', 'jobs' => 'work_jobs', 'quotes' => 'quotes', 'hours' => 'hours', 'invoices' => 'invoices'];

    private const array CERTAIN = ['rate', 'price', 'net', 'vat', 'gross', 'starts_on', 'ends_on', 'quoted_on', 'issued_on', 'due_on', 'paid_on', 'worked_on', 'customer'];

    /** @return array{lost: list<string>, wrong: list<string>, wrongMerges: list<string>, clean: int, cleanImported: int, asked: list<string>, other: list<string>} */
    public static function run(int $importId, array $key): array
    {
        $out = ['lost' => [], 'wrong' => [], 'wrongMerges' => [], 'clean' => 0, 'cleanImported' => 0, 'asked' => [], 'other' => []];
        $rows = DB::table('import_rows')->where('import_id', $importId)->get();
        $listed = DB::table('import_listed')->where('import_id', $importId)->get();
        $shown = [...$listed->pluck('text'), ...$rows->flatMap(fn ($r) => self::strings(json_decode($r->raw, true)))];
        $known = [];
        foreach ($key['rows'] as $want) {
            $place = "{$want['sheet']} row {$want['row']}";
            $clean = ($want['clean'] ?? false) === true;
            $out['clean'] += (int) $clean;
            $got = $rows->first(fn ($r) => $r->sheet === $want['sheet'] && (int) $r->row === $want['row'] && (! isset($want['table']) || $r->kind === $want['table']));
            if (! $got) {
                $isListed = $listed->contains(fn ($l) => $l->sheet === $want['sheet'] && (int) $l->row === $want['row']);
                $out[$isListed ? 'other' : 'lost'][] = "$place: ".($isListed ? 'only listed, not taken as a row' : 'gone');

                continue;
            }
            $known[$got->id] = true;
            if ($got->status === 'needs_you') {
                $why = implode('; ', array_column(json_decode($got->asks, true), 'why'));
                if ($want['ends'] !== 'needs_you') {
                    $out['asked'][] = ($clean ? 'CLEAN ' : '')."$place: $why";
                }

                continue;
            }
            $record = self::record($got->kind, (int) $got->record_id);
            $origin = "{$record['source_sheet']} row {$record['source_row']}";
            if ($got->status === 'merged') {
                if ($want['ends'] !== 'merged' || $want['into'] !== $origin) {
                    $out[$got->kind === 'customers' ? 'wrongMerges' : 'wrong'][] = "$place: merged into $origin, the key says ".($want['into'] ?? $want['ends']);
                }

                continue;
            }
            if ($want['ends'] !== 'imported') {
                $out['wrong'][] = "$place: imported, the key says {$want['ends']}";

                continue;
            }
            $out['cleanImported'] += (int) $clean;
            foreach ($want['values'] as $field => $value) {
                $is = $record[$field] ?? null;
                if ($field === 'customer' ? self::letters($is) !== self::letters($value) : $is !== $value) {
                    $out[in_array($field, self::CERTAIN, true) ? 'wrong' : 'other'][] = "$place: $field is ".json_encode($is, JSON_UNESCAPED_UNICODE).', the key says '.json_encode($value, JSON_UNESCAPED_UNICODE);
                }
            }
        }
        foreach ($rows as $r) {
            if (! isset($known[$r->id])) {
                $out[$r->status === 'imported' ? 'wrong' : 'other'][] = "{$r->sheet} row {$r->row}: {$r->status} as {$r->kind}, the key has no such row";
            }
        }
        foreach ($key['listed'] as $want) {
            if (! array_any($shown, fn ($text) => str_contains(self::plain($text), self::plain($want['text'])))) {
                $out['lost'][] = "{$want['sheet']}: \"{$want['text']}\" is shown nowhere";
            }
        }

        return $out;
    }

    private static function record(string $kind, int $id): array
    {
        $r = (array) DB::table(self::TABLES[$kind])->find($id);
        $r['customer'] = isset($r['customer_id']) ? DB::table('customers')->where('id', $r['customer_id'])->value('name') : null;
        $r['worker'] = isset($r['staff_id']) ? DB::table('staff')->where('id', $r['staff_id'])->value('name') : null;
        $r['job'] = isset($r['job_id']) ? DB::table('work_jobs')->where('id', $r['job_id'])->value('number') : null;

        return $r;
    }

    /** @return list<string> */
    private static function strings(mixed $v): array
    {
        return is_array($v) ? array_merge([], ...array_map(self::strings(...), array_values($v))) : [(string) $v];
    }

    private static function plain(string $s): string
    {
        return trim((string) preg_replace('~\s+~u', ' ', $s));
    }

    private static function letters(?string $s): string
    {
        return (string) preg_replace('~[^\p{L}\p{N}]~u', '', mb_strtolower($s ?? ''));
    }
}
