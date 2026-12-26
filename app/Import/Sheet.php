<?php

namespace App\Import;

final class Sheet
{
    /** @var array<int, array<int, Cell>> row => column => cell */
    public array $cells = [];

    /** @var array<int, true> */
    public array $hiddenRows = [];

    /** @var list<array{0:int,1:int,2:int,3:int}> merged areas: first row, first column, last row, last column */
    public array $merges = [];

    /** @var array<string, string> cell address => comment text */
    public array $comments = [];

    public function __construct(public readonly string $name, public readonly bool $hidden = false) {}

    /** The merged area that covers a cell, if any. @return array{0:int,1:int,2:int,3:int}|null */
    public function mergeAt(int $row, int $col): ?array
    {
        foreach ($this->merges as $m) {
            if ($row >= $m[0] && $row <= $m[2] && $col >= $m[1] && $col <= $m[3]) {
                return $m;
            }
        }

        return null;
    }
}
