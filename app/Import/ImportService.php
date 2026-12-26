<?php

namespace App\Import;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Preview, import, later answers and undo. Everything that writes is one transaction (RULES 6). */
final class ImportService
{
    public const array TABLES = ['customers' => 'customers', 'staff' => 'staff', 'jobs' => 'work_jobs', 'quotes' => 'quotes', 'hours' => 'hours', 'invoices' => 'invoices'];

    private const array LINK_COLUMNS = ['customer' => 'customer_id', 'worker' => 'staff_id', 'job' => 'job_id'];

    public function __construct(private readonly WorkbookReader $reader = new WorkbookReader) {}

    /**
     * Keeps the file and returns the import's id. The very same file is pointed at its earlier import instead.
     *
     * @return array{id:int, already:bool}
     */
    public function upload(string $path, string $name, ?int $userId = null): array
    {
        PackageCheck::inspect($path);
        $hash = hash_file('sha256', $path);
        $earlier = DB::table('imports')->where('file_hash', $hash)->where('state', 'done')->value('id');
        if ($earlier) {
            return ['id' => (int) $earlier, 'already' => true];
        }
        $kept = "imports/$hash.xlsx";
        Storage::disk('local')->put($kept, file_get_contents($path));
        $id = DB::table('imports')->insertGetId(['file_name' => mb_substr(basename($name), 0, 200), 'file_hash' => $hash, 'file_path' => $kept,
            'answers' => '{}', 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]);

        return ['id' => $id, 'already' => false];
    }

    /** @param array<string, string> $answers */
    public function preview(int $id, array $answers = []): Plan
    {
        return $this->plan($this->row($id), $answers);
    }

    /**
     * @param  array<string, string>  $answers
     * @param  string  $digest  Plan::digest() of the preview the person agreed to
     */
    public function commit(int $id, string $digest, array $answers = []): Plan
    {
        return $this->alone(function () use ($id, $digest, $answers) {
            $import = $this->row($id);
            if ($import->state !== 'preview') {
                throw new RefusedFile('This import is already finished.');
            }
            if (DB::table('imports')->where('file_hash', $import->file_hash)->where('state', 'done')->exists()) {
                throw new RefusedFile('This file has been imported already.');
            }
            $plan = $this->plan($import, $answers);
            if (! hash_equals($plan->digest(), $digest)) {
                throw new RefusedFile('The app has changed since this preview. Look at the new preview first.');
            }
            $this->write($import, $plan, $answers);
            foreach (array_chunk($plan->listed, 500) as $some) {
                DB::table('import_listed')->insert(array_map(fn (Listed $l) => ['import_id' => $import->id, 'kind' => $l->kind, 'sheet' => $l->sheet, 'row' => $l->row, 'text' => $l->text], $some));
            }

            return $plan;
        });
    }

    /**
     * Answers questions of a finished import: rows that no longer need anyone are added now, finished rows are not touched.
     *
     * @param  array<string, string>  $answers
     */
    public function answer(int $id, array $answers): Plan
    {
        return $this->alone(function () use ($id, $answers) {
            $import = $this->row($id);
            if ($import->state !== 'done') {
                throw new RefusedFile('Only a finished import can be answered here.');
            }
            $answers += json_decode($import->answers, true);
            $plan = $this->plan($import, $answers);
            $this->write($import, $plan, $answers);

            return $plan;
        });
    }

    public function undo(int $id): void
    {
        $this->alone(function () use ($id) {
            $import = $this->row($id);
            if ($import->state !== 'done') {
                throw new RefusedFile('Only a finished import can be undone.');
            }
            if ($blockers = $this->undoBlockers($id)) {
                throw new RefusedFile("This import can't be undone any more: ".implode('; ', array_slice($blockers, 0, 20)).'.');
            }
            foreach (array_reverse(self::TABLES) as $table) {
                DB::table($table)->where('import_id', $id)->delete();
            }
            foreach (DB::table('import_fills')->where('import_id', $id)->get() as $f) {
                DB::table($f->record_table)->where('id', $f->record_id)->update([$f->field => null]);
            }
            DB::table('imports')->where('id', $id)->update(['state' => 'undone', 'updated_at' => now()]);
        });
    }

    /** @return list<string> */
    public function undoBlockers(int $id): array
    {
        $found = [];
        $label = fn (string $table, object $r) => rtrim(str_replace('work_', '', $table), 's').' '.($r->number ?? $r->name ?? $r->id);
        foreach (self::TABLES as $table) {
            foreach (DB::table($table)->where('import_id', $id)->where('version', '>', 1)->lockForUpdate()->get() as $r) {
                $found[] = $label($table, $r).' was edited';
            }
        }
        $points = [['work_jobs', 'customer_id', 'customers'], ['work_jobs', 'staff_id', 'staff'], ['quotes', 'customer_id', 'customers'], ['quotes', 'job_id', 'work_jobs'],
            ['invoices', 'customer_id', 'customers'], ['invoices', 'job_id', 'work_jobs'], ['hours', 'staff_id', 'staff'], ['hours', 'job_id', 'work_jobs']];
        foreach ($points as [$from, $column, $to]) {
            $newer = DB::table($from)->join($to, "$to.id", '=', "$from.$column")->where("$to.import_id", $id)
                ->where(fn ($q) => $q->whereNull("$from.import_id")->orWhere("$from.import_id", '<>', $id))->select("$from.*")->get();
            foreach ($newer as $r) {
                $found[] = $label($from, $r)." belongs to one of its $to";
            }
        }
        foreach (DB::table('users')->join('staff', 'staff.id', '=', 'users.staff_id')->where('staff.import_id', $id)->pluck('users.name') as $name) {
            $found[] = "the login of $name belongs to one of its staff";
        }
        foreach (self::TABLES as $table) {
            $merged = DB::table('import_rows')->join($table, "$table.id", '=', 'import_rows.record_id')->join('imports', 'imports.id', '=', 'import_rows.import_id')
                ->where('import_rows.record_table', $table)->where("$table.import_id", $id)->where('import_rows.import_id', '<>', $id)->where('imports.state', 'done')
                ->distinct()->pluck('imports.file_name');
            foreach ($merged as $name) {
                $found[] = "rows of the later import \"$name\" were merged into its $table";
            }
        }
        foreach (DB::table('import_fills')->where('import_id', $id)->get() as $f) {
            if ((string) DB::table($f->record_table)->where('id', $f->record_id)->value($f->field) !== $f->value) {
                $found[] = "the {$f->field} it filled in was edited";
            }
        }

        return array_values(array_unique($found));
    }

    // ---- inside ----------------------------------------------------------------------------------------------------

    private function row(int $id): object
    {
        return DB::table('imports')->where('id', $id)->first() ?? throw new RefusedFile('There is no such import.');
    }

    private function alone(\Closure $work): mixed
    {
        return DB::transaction(function () use ($work) {
            DB::table('import_gate')->where('id', 1)->lockForUpdate()->first();

            return $work();
        });
    }

    private function plan(object $import, array $answers): Plan
    {
        $book = $this->reader->read(Storage::disk('local')->path($import->file_path));

        return (new Planner($this->known((int) $import->id), $answers))->plan($book);
    }

    /** Everything in the app except what this import itself has added. */
    private function known(int $importId): Known
    {
        $rows = fn (string $table) => DB::table($table)->where(fn ($q) => $q->whereNull('import_id')->orWhere('import_id', '<>', $importId))
            ->orderBy('id')->get()->mapWithKeys(fn ($r) => [$r->id => [
                ...(array) $r,
                'customer' => isset($r->customer_id) ? "db:{$r->customer_id}" : null,
                'worker' => isset($r->staff_id) ? "db:{$r->staff_id}" : null,
                'job' => isset($r->job_id) ? "db:{$r->job_id}" : null,
            ]])->all();
        $known = new Known($rows('customers'), $rows('staff'), $rows('work_jobs'), $rows('quotes'), $rows('invoices'), $rows('hours'));
        foreach (DB::table('import_fills')->where('import_id', $importId)->where('record_table', 'customers')->get() as $f) {
            $known->customers[$f->record_id][$f->field] = null;
        }

        return $known;
    }

    private function write(object $import, Plan $plan, array $answers): void
    {
        $done = DB::table('import_rows')->where('import_id', $import->id)->whereNotNull('record_id')->pluck('record_id', 'unit')->all();
        $before = array_fill_keys(array_keys($done), true);
        $made = DB::table('customers')->where('import_id', $import->id)->whereNull('source_row')->pluck('id', 'name')
            ->mapWithKeys(fn ($id, $name) => ['new:customers:'.Names::key($name) => $id])->all()
            + DB::table('staff')->where('import_id', $import->id)->whereNull('source_row')->pluck('id', 'name')
                ->mapWithKeys(fn ($id, $name) => ['new:staff:'.Names::key($name) => $id])->all();

        foreach (['customers' => $plan->newCustomers, 'staff' => $plan->newStaff] as $table => $names) {
            foreach ($names as $key => $name) {
                $made["new:$table:$key"] ??= DB::table($table)->insertGetId(['name' => $name, 'import_id' => $import->id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $find = function (string $ref) use (&$done, $made): int {
            [$type, $rest] = explode(':', $ref, 2);

            return (int) match ($type) {
                'db' => $rest,
                'row' => $done[$rest] ?? throw new \LogicException("Nothing was stored for $rest."),
                'new' => $made[$ref] ?? throw new \LogicException("Nothing was stored for $ref."),
            };
        };

        $written = [];
        foreach ($plan->units as $u) {
            if (isset($done[$u->id])) {
                continue;
            }
            $table = self::TABLES[$u->kind()];
            $status = $u->status();
            $recordId = null;
            if ($status === Unit::IMPORTED) {
                $links = [];
                foreach ($u->links as $field => $ref) {
                    $links[self::LINK_COLUMNS[$field]] = $find($ref);
                }
                $recordId = DB::table($table)->insertGetId([...$u->values, ...$links, 'import_id' => $import->id, 'source_sheet' => $u->table->sheet->name,
                    'source_row' => $u->row, 'extra' => $u->extra ? json_encode($u->extra, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null, 'created_at' => now(), 'updated_at' => now()]);
                $written[$table][$u->id] = $recordId;
            } elseif ($status === Unit::MERGED) {
                $recordId = $find($u->into);
                $this->fill((int) $import->id, $table, $recordId, $u->fills);
            }
            if ($recordId !== null) {
                $done[$u->id] = $recordId;
            }
            $json = fn (array $v) => json_encode($v, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            DB::table('import_rows')->updateOrInsert(['import_id' => $import->id, 'unit' => $u->id], [
                'sheet' => $u->table->sheet->name, 'row' => $u->row, 'kind' => $u->kind(), 'status' => $status, 'record_table' => $recordId ? $table : null,
                'record_id' => $recordId, 'because' => $u->because ?: null, 'raw' => $json($u->raw), 'money' => $json($u->money), 'asks' => $json($u->asks), 'notes' => $json($u->notes),
            ]);
        }
        $this->mustBeStored($plan, $before, $written);
        DB::table('imports')->where('id', $import->id)->update(['state' => 'done', 'updated_at' => now(), 'answers' => json_encode((object) $answers, JSON_THROW_ON_ERROR),
            'counts' => json_encode($plan->counts()), 'money' => json_encode($plan->money($answers))]);
    }

    /** Fills empty fields only; a value that is already there is never replaced. */
    private function fill(int $importId, string $table, int $recordId, array $fills): void
    {
        foreach ($fills as $field => $value) {
            if (DB::table($table)->where('id', $recordId)->whereNull($field)->update([$field => $value])) {
                // A record this same import made is removed as a whole on undo.
                if ((int) DB::table($table)->where('id', $recordId)->value('import_id') !== $importId) {
                    DB::table('import_fills')->insert(['import_id' => $importId, 'record_table' => $table, 'record_id' => $recordId, 'field' => $field, 'value' => $value]);
                }
            }
        }
    }

    /**
     * Reads the new records back and adds them up again before the transaction is allowed to finish.
     *
     * @param  array<string, true>  $before  units that were stored by an earlier run of this import
     * @param  array<string, array<string, int>>  $written  table => unit => record id
     */
    private function mustBeStored(Plan $plan, array $before, array $written): void
    {
        foreach (self::TABLES as $kind => $table) {
            $new = array_filter($plan->units, fn (Unit $u) => $u->kind() === $kind && $u->status() === Unit::IMPORTED && ! isset($before[$u->id]));
            $ids = $written[$table] ?? [];
            $columns = Headings::MONEY[$kind];
            $count = 0;
            $sums = array_fill_keys($columns, 0);
            foreach (array_chunk(array_values($ids), 1000) as $some) {
                foreach (DB::table($table)->whereIn('id', $some)->get(['id', ...$columns]) as $r) {
                    $count++;
                    foreach ($columns as $c) {
                        $sums[$c] += (int) $r->$c;
                    }
                }
            }
            if ($count !== count($new) || array_diff_key($new, $ids)) {
                throw new \LogicException(count($new)." $kind should have been stored, $count were.");
            }
            foreach ($columns as $c) {
                $expected = array_sum(array_map(fn (Unit $u) => $u->money[$c] ?? 0, $new));
                if ($sums[$c] !== $expected) {
                    throw new \LogicException("The $c amounts stored for $kind are {$sums[$c]} pence, the workbook has $expected.");
                }
            }
        }
    }
}
