<?php

namespace App\Import;

final class Table
{
    /** @var list<int> rows that hold records */
    public array $rows = [];

    public int $lastTotals = 0;

    public function __construct(
        public readonly string $kind,
        public readonly Sheet $sheet,
        public readonly int $headingRow,
        public readonly int $firstCol,
        public readonly int $lastCol,
        /** @var array<int, string> column => field */
        public array $fields,
        /** @var array<int, string> column => heading as written */
        public readonly array $headings,
    ) {}

    public function id(): string
    {
        return "{$this->sheet->name}!{$this->headingRow}:{$this->firstCol}";
    }

    /** @return array<int, Cell> the row's cells inside this table */
    public function cells(int $row): array
    {
        return array_filter($this->sheet->cells[$row] ?? [], fn (int $c) => $c >= $this->firstCol && $c <= $this->lastCol, ARRAY_FILTER_USE_KEY);
    }

    /**
     * The cells that count for a field, including one merged down from a row above.
     *
     * @return list<Cell>
     */
    public function field(int $row, string $field): array
    {
        $cells = [];
        foreach ($this->fields as $col => $name) {
            if ($name === $field && ($cell = $this->cellFor($row, $col))) {
                $cells[] = $cell;
            }
        }

        return $cells;
    }

    private function cellFor(int $row, int $col): ?Cell
    {
        if (isset($this->sheet->cells[$row][$col])) {
            return $this->sheet->cells[$row][$col];
        }
        $m = $this->sheet->mergeAt($row, $col);

        return $m && $m[1] === $col && $m[0] > $this->headingRow ? ($this->sheet->cells[$m[0]][$col] ?? null) : null;
    }

    public function heading(string $field): string
    {
        $col = array_search($field, $this->fields, true);

        return $col === false ? $field : trim($this->headings[$col]);
    }
}
