<?php

namespace App\Import;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/** Finds the tables on a sheet and says what every other non-empty cell is (RULES 2). */
final class TableFinder
{
    private const string TOTAL = '~^(grand |sub ?|sub-)?totals?( (for|net|gross|hours|due|to date|vat|ex|inc)\b.*)?\s*:?$~i';

    private const string NOTE = '~^(notes?|nb|n\.b\.?|key)\s*:|^\*~i';

    /** Words that also start names of firms (Notes & Co, NB Joinery), so they only count in a cell on its own. */
    private const string LONE_NOTE = '~^(notes?|nb|n\.b\.?|updated|last updated|printed)(\W|$)~i';

    /** @var list<Listed> */
    public array $listed = [];

    /** @return list<Table> */
    public function find(Sheet $sheet): array
    {
        $tables = [];
        foreach ($sheet->cells as $row => $cells) {
            foreach ($this->headingRow($sheet, $row, $cells) as $table) {
                $tables[] = $table;
            }
        }
        foreach ($sheet->cells as $row => $cells) {
            $this->placeRow($sheet, $row, $cells, $tables);
        }

        return $tables;
    }

    /** @return list<Table> */
    private function headingRow(Sheet $sheet, int $row, array $cells): array
    {
        // Merged headings: downwards counts here, sideways names every column it covers.
        $headings = [];
        foreach ($cells as $col => $cell) {
            if (! is_string($cell->value) || $cell->formula !== null) {
                return [];
            }
            $headings[$col] = $cell->text();
        }
        foreach ($sheet->merges as [$r1, $c1, $r2, $c2]) {
            if ($r1 <= $row && $r2 >= $row && isset($sheet->cells[$r1][$c1])) {
                if ($r2 > $row) {
                    unset($headings[$c1]); // the heading counts on its last line

                    continue;
                }
                if ($c2 - $c1 > 30) {
                    continue;
                }
                for ($c = $c1; $c <= $c2; $c++) {
                    $headings[$c] = $sheet->cells[$r1][$c1]->text();
                }
            }
        }
        if (count($headings) < 2) {
            return [];
        }
        ksort($headings);

        $blocks = [];
        $previous = null;
        foreach ($headings as $col => $text) {
            if ($previous === null || $col > $previous + 1) {
                $blocks[] = [];
            }
            $blocks[array_key_last($blocks)][$col] = $text;
            $previous = $col;
        }
        $matches = array_map(Headings::match(...), $blocks);
        if (count($blocks) > 1 && in_array(null, $matches, true)) {
            $whole = Headings::match($headings);
            [$blocks, $matches] = $whole ? [[$headings], [$whole]] : [$blocks, $matches];
        }
        $tables = [];
        foreach ($matches as $i => $match) {
            if ($match) {
                $tables[] = new Table($match['table'], $sheet, $row, array_key_first($blocks[$i]), array_key_last($blocks[$i]), $match['fields'], $blocks[$i]);
            }
        }

        return $tables;
    }

    private function placeRow(Sheet $sheet, int $row, array $cells, array $tables): void
    {
        $here = [];
        foreach ($tables as $t) {
            if ($t->headingRow === $row) {
                $own = $t->cells($row);
                $this->list('heading row', $sheet, $row, $own);
                $cells = array_diff_key($cells, $own);
            } elseif ($t->headingRow < $row) {
                // A later table takes over the columns it shares with an earlier one.
                $here = array_filter($here, fn (Table $o) => $o->lastCol < $t->firstCol || $o->firstCol > $t->lastCol);
                $here[] = $t;
            }
        }
        foreach ($here as $t) {
            $own = array_intersect_key($t->cells($row), $cells);
            if (! $own) {
                continue;
            }
            $cells = array_diff_key($cells, $own);
            $kind = $this->kindOfRow($t, $row, $own);
            if ($kind === null) {
                $t->rows[] = $row;
            } else {
                $this->list($kind, $sheet, $row, $own);
                if ($kind === 'totals row') {
                    $this->compareTotals($t, $row, $own);
                }
            }
        }
        if ($cells) {
            $this->list($here || array_any($tables, fn ($t) => $t->headingRow === $row) ? 'cell outside the table' : ($tables ? 'text outside the tables' : 'sheet without a table the app knows'), $sheet, $row, $cells);
        }
    }

    /** null = a record */
    private function kindOfRow(Table $t, int $row, array $own): ?string
    {
        $texts = array_filter($own, fn (Cell $c) => is_string($c->value) && $c->formula === null);
        $first = $texts ? reset($texts)->text() : '';
        if ($first !== '' && preg_match(self::TOTAL, $first)) {
            return 'totals row';
        }
        if (reset($own)->text() === $first && ((count($own) <= 2 && preg_match(self::NOTE, $first)) || (count($own) === 1 && preg_match(self::LONE_NOTE, $first)))) {
            return 'note';
        }
        if (count($own) === 1 && $texts && $t->kind !== 'customers' && str_contains($first, ' ') && ! preg_match('~^\S*\d\S*$~', $first)) {
            return 'note';
        }

        return null;
    }

    private function compareTotals(Table $t, int $row, array $own): void
    {
        foreach (Headings::MONEY[$t->kind] as $field) {
            $printed = $t->field($row, $field)[0] ?? null;
            if (! $printed || ! isset($own[$printed->col])) {
                continue;
            }
            $value = Values::money($printed);
            $sum = $sinceLast = $unread = 0;
            foreach ($t->rows as $r) {
                foreach ($t->field($r, $field) as $cell) {
                    $reading = Values::money($cell);
                    $sum += $reading->value ?? 0;
                    $sinceLast += $r > $t->lastTotals ? $reading->value ?? 0 : 0;
                    $unread += (int) $reading->asks();
                }
            }
            // A subtotal may cover all rows above it or only those since the subtotal before.
            if ($value->asks() || ! in_array($value->value, [$sum, $sinceLast], true)) {
                $this->listed[] = new Listed('total does not match', $t->sheet->name, $row, sprintf('"%s" says %s, the rows above add up to £%s%s',
                    $t->heading($field), $printed->shown(), number_format($sum / 100, 2), $unread ? " without $unread that could not be read" : ''));
            }
        }
        $t->lastTotals = $row;
    }

    /** @param array<int, Cell> $cells */
    private function list(string $kind, Sheet $sheet, int $row, array $cells): void
    {
        $text = implode(' | ', array_map(fn (Cell $c) => $c->shown(), $cells));
        $this->listed[] = new Listed($kind, $sheet->name, $row, $text, array_values(array_map(fn (Cell $c) => $c->at, $cells)));
    }

    public static function column(int $col): string
    {
        return Coordinate::stringFromColumnIndex($col);
    }
}
