<?php

namespace App\Import;

/** One source row on its way to being imported, merged, left out or asked about. */
final class Unit
{
    public const string IMPORTED = 'imported';

    public const string MERGED = 'merged';

    public const string NEEDS_YOU = 'needs_you';

    public const string LEFT_OUT = 'left_out';

    /** @var array<string, string|int> field => value ready to store */
    public array $values = [];

    /** @var array<string, string> customer|job|worker => 'db:ID', 'row:UNIT' or 'new:NAMEKEY' */
    public array $links = [];

    /** @var array<string, string> heading => text, for columns the app doesn't know */
    public array $extra = [];

    /** @var array<string, string> cell address => what it shows */
    public array $raw = [];

    /** @var array<string, ?int> money field => pence, null when it can't be read */
    public array $money = [];

    /** @var list<array{field:string, why:string, key:string, options:array<string,string>}> */
    public array $asks = [];

    /** @var list<string> */
    public array $notes = [];

    public bool $leftOut = false;

    /** For a merged row: the record it went into, and why. */
    public ?string $into = null;

    public string $because = '';

    /** @var array<string, string> fields this row fills in on the record it went into */
    public array $fills = [];

    public function __construct(public readonly string $id, public readonly Table $table, public readonly int $row) {}

    public function kind(): string
    {
        return $this->table->kind;
    }

    public function status(): string
    {
        return match (true) {
            $this->leftOut => self::LEFT_OUT,
            $this->asks !== [] => self::NEEDS_YOU,
            $this->into !== null => self::MERGED,
            default => self::IMPORTED,
        };
    }

    public function ask(string $field, string $why, ?string $key = null, array $options = []): void
    {
        $this->asks[] = ['field' => $field, 'why' => $why, 'key' => $key ?? "row|{$this->id}", 'options' => $options];
    }

    /** Where links to this row should point. */
    public function ref(): string
    {
        return $this->into ?? "row:{$this->id}";
    }

    public function place(): string
    {
        return "{$this->table->sheet->name} row {$this->row}";
    }
}
