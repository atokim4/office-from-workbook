<?php

namespace App\Import;

/** What an import would do. Nothing has been written yet. */
final class Plan
{
    /** @var array<string, Unit> */
    public array $units = [];

    /** @var list<Listed> */
    public array $listed = [];

    /** @var list<Table> */
    public array $tables = [];

    /** @var array<string, string> name key => name, customers that exist only because a row mentions them */
    public array $newCustomers = [];

    /** @var array<string, string> */
    public array $newStaff = [];

    public int $cells = 0;

    /** @return array<string, int> */
    public function counts(): array
    {
        $n = ['rows' => count($this->units), Unit::IMPORTED => 0, Unit::MERGED => 0, Unit::NEEDS_YOU => 0, Unit::LEFT_OUT => 0];
        foreach ($this->units as $u) {
            $n[$u->status()]++;
        }

        return $n;
    }

    /**
     * Money per sheet and column. The source side is read from the cells again, not from the units, so a unit that was
     * lost or changed on the way shows up as a difference.
     *
     * @return list<array{sheet:string, kind:string, field:string, heading:string, source:int, unread:int, imported:int, merged:int, needs_you:int, left_out:int}>
     */
    public function money(array $answers = []): array
    {
        $lines = [];
        foreach ($this->tables as $t) {
            foreach ($t->fields as $field) {
                if (! in_array($field, [...Headings::MONEY[$t->kind], 'amount'], true)) {
                    continue;
                }
                $line = &$lines["{$t->sheet->name}|{$t->kind}|$field"];
                $line ??= ['sheet' => $t->sheet->name, 'kind' => $t->kind, 'field' => $field, 'heading' => $t->heading($field),
                    'source' => 0, 'unread' => 0, 'imported' => 0, 'merged' => 0, 'needs_you' => 0, 'left_out' => 0];
                foreach ($t->rows as $row) {
                    foreach ($t->field($row, $field) as $cell) {
                        if ($cell->row !== $row) {
                            continue;
                        }
                        $r = Values::money(Planner::answered($cell, $t->sheet->name, $answers) ?? $cell);
                        $line['source'] += $r->value ?? 0;
                        $line['unread'] += (int) $r->asks();
                    }
                }
                unset($line);
            }
        }
        foreach ($this->units as $u) {
            foreach ($u->money as $field => $pence) {
                $lines["{$u->table->sheet->name}|{$u->kind()}|$field"][$u->status()] += $pence ?? 0;
            }
        }

        return array_values($lines);
    }

    /** Stops everything if a cell is missing, counted twice, or the money doesn't add up. */
    public function mustAddUp(array $answers = []): void
    {
        $seen = [];
        $count = function (string $sheet, array $cells) use (&$seen) {
            foreach ($cells as $at) {
                $seen["$sheet!$at"] = ($seen["$sheet!$at"] ?? 0) + 1;
            }
        };
        foreach ($this->listed as $l) {
            $count($l->sheet, $l->cells);
        }
        foreach ($this->units as $u) {
            $count($u->table->sheet->name, array_keys($u->raw));
        }
        if (count($seen) !== $this->cells || array_any($seen, fn ($n) => $n !== 1)) {
            throw new \LogicException(sprintf('Cells in the workbook: %d, accounted for: %d (%d of them more than once).',
                $this->cells, count($seen), count(array_filter($seen, fn ($n) => $n > 1))));
        }
        foreach ($this->money($answers) as $m) {
            if ($m['source'] !== $m['imported'] + $m['merged'] + $m['needs_you'] + $m['left_out']) {
                throw new \LogicException("The amounts of {$m['heading']} on {$m['sheet']} don't add up.");
            }
        }
    }

    /** Changes whenever anything the person saw in the preview would come out differently. */
    public function digest(): string
    {
        $all = array_map(fn (Unit $u) => [$u->id, $u->status(), $u->values, $u->links, $u->into, $u->fills, $u->extra, array_column($u->asks, 'why')], array_values($this->units));

        return hash('sha256', json_encode($all, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
