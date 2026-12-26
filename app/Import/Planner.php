<?php

namespace App\Import;

/** Decides for every source row where it ends (RULES 1, 3, 4, 5). Pure: the same input always gives the same plan. */
final class Planner
{
    private const array DATES = ['starts_on', 'ends_on', 'quoted_on', 'issued_on', 'due_on', 'worked_on'];

    private const array ORDER = ['customers', 'staff', 'jobs', 'quotes', 'hours', 'invoices'];

    private const array LINKS = ['customer' => 'customers', 'worker' => 'staff', 'job' => 'jobs'];

    private Plan $plan;

    /** @var array<string, list<array<string, mixed>>> people by table: ref, name, keys, fields, open */
    private array $people;

    /** @var array<string, array<string, string>> "table id" => column => what to do with real dates */
    private array $suspicious = [];

    /** @param array<string, string> $answers question key => answer */
    public function __construct(private readonly Known $known, private readonly array $answers = []) {}

    /** @param array{sheets: list<Sheet>, package: array} $book */
    public function plan(array $book): Plan
    {
        $this->plan = new Plan;
        $this->people = ['customers' => [], 'staff' => []];
        foreach (['customers', 'staff'] as $kind) {
            foreach ($this->known->$kind as $id => $row) {
                $this->people[$kind][] = ['ref' => "db:$id", 'name' => $row['name'], 'keys' => [Names::key($row['name'])], 'fields' => $row, 'open' => null, 'where' => 'the app'];
            }
        }
        $finder = new TableFinder;
        foreach ($book['sheets'] as $sheet) {
            $this->plan->cells += array_sum(array_map(count(...), $sheet->cells));
            if ($sheet->hidden && $sheet->cells) {
                $finder->listed[] = new Listed('hidden sheet', $sheet->name, null, count($sheet->cells).' filled rows');
            }
            array_push($this->plan->tables, ...$finder->find($sheet));
            foreach ($sheet->comments as $at => $text) {
                $finder->listed[] = new Listed('comment', $sheet->name, (int) preg_replace('~\D~', '', $at), "$at: $text");
            }
        }
        $this->plan->listed = $finder->listed;
        $this->listPackage($book['package']);

        foreach ($this->plan->tables as $t) {
            $this->settleAmount($t);
            $this->suspicious[$t->id()] = $this->suspiciousDates($t);
            foreach ($t->headings as $col => $heading) {
                if (! isset($t->fields[$col])) {
                    $this->plan->listed[] = new Listed('column the app does not know', $t->sheet->name, $t->headingRow, TableFinder::column($col).": $heading");
                }
            }
        }
        foreach (self::ORDER as $kind) {
            $units = $this->read($kind);
            match ($kind) {
                'customers', 'staff' => $this->placePeople($kind, $units),
                'hours' => $this->placeHours($units),
                default => $this->placeNumbered($kind, $units),
            };
        }
        $used = [];
        foreach ($this->plan->units as $u) {
            if ($u->status() === Unit::IMPORTED) {
                $used += array_fill_keys($u->links, true);
            }
        }
        foreach (['newCustomers' => 'customer', 'newStaff' => 'worker'] as $list => $_) {
            $prefix = $list === 'newCustomers' ? 'new:customers:' : 'new:staff:';
            $this->plan->$list = array_filter($this->plan->$list, fn (string $key) => isset($used[$prefix.$key]), ARRAY_FILTER_USE_KEY);
            foreach ($this->plan->$list as $name) {
                $this->plan->listed[] = new Listed($list === 'newCustomers' ? 'new customer made from a name on another row' : 'new staff member made from a name on another row', '', null, $name);
            }
        }
        $this->plan->mustAddUp($this->answers);

        return $this->plan;
    }

    private function listPackage(array $package): void
    {
        foreach ($package['textBoxes'] as $text) {
            $this->plan->listed[] = new Listed('text box', '', null, $text);
        }
        foreach (['pictures' => 'pictures', 'charts' => 'charts', 'externalLinks' => 'links to other workbooks'] as $key => $label) {
            if ($package[$key]) {
                $this->plan->listed[] = new Listed($label, '', null, $package[$key]." in the file, not read");
            }
        }
    }

    /** "Amount" says nothing about VAT unless the other columns do. */
    private function settleAmount(Table $t): void
    {
        $col = array_search('amount', $t->fields, true);
        if ($col === false) {
            return;
        }
        $has = array_flip($t->fields);
        $meaning = match (true) {
            isset($has['net'], $has['vat'], $has['gross']) => null,
            isset($has['net'], $has['vat']) => 'gross',
            isset($has['vat'], $has['gross']) => 'net',
            in_array($this->answers["amount|{$t->id()}"] ?? '', ['net', 'gross'], true) => $this->answers["amount|{$t->id()}"],
            default => 'amount',
        };
        if ($meaning === null || ($meaning !== 'amount' && isset($has[$meaning]))) {
            unset($t->fields[$col]);
        } else {
            $t->fields[$col] = $meaning;
        }
    }

    /** @return array<string, string> */
    private function suspiciousDates(Table $t): array
    {
        $found = [];
        foreach ($t->fields as $col => $field) {
            if (! in_array($field, self::DATES, true)) {
                continue;
            }
            $real = 0;
            $late = $dayFirst = false;
            foreach ($t->rows as $row) {
                $c = $t->sheet->cells[$row][$col] ?? null;
                if ($c?->isDate && ($d = Values::fromSerial((float) $c->value, $c->date1904))) {
                    $real++;
                    $late = $late || (int) $d->format('j') > 12;
                } elseif ($c) {
                    $dayFirst = $dayFirst || Values::onlyDayFirst($c);
                }
            }
            if ($real >= 4 && ! $late && $dayFirst) {
                $found[$col] = $this->answers['swapped|'.$this->columnKey($t, $col)] ?? 'ask';
            }
        }

        return $found;
    }

    private function columnKey(Table $t, int $col): string
    {
        return "{$t->id()}:$col";
    }

    /** The cell a person typed instead of the one in the file, or null. */
    public static function answered(Cell $c, string $sheet, array $answers): ?Cell
    {
        $typed = $answers["cell|$sheet!{$c->at}"] ?? null;

        return $typed === null ? null : new Cell($c->row, $c->col, $c->at, trim($typed));
    }

    /** @return list<Unit> */
    private function read(string $kind): array
    {
        $units = [];
        foreach ($this->plan->tables as $t) {
            if ($t->kind !== $kind) {
                continue;
            }
            foreach ($t->rows as $row) {
                $u = new Unit("{$t->sheet->name}!$row:{$t->firstCol}", $t, $row);
                $this->plan->units[$u->id] = $units[] = $u;
                $this->readRow($u);
            }
        }

        return $units;
    }

    private function readRow(Unit $u): void
    {
        $t = $u->table;
        $crossed = false;
        foreach ($t->cells($u->row) as $col => $cell) {
            $u->raw[$cell->at] = $cell->shown();
            $crossed = $crossed || $cell->crossedOut;
            if (! isset($t->fields[$col])) {
                $heading = $t->headings[$col] ?? 'column '.TableFinder::column($col);
                $u->extra[$heading.(isset($u->extra[$heading]) ? ' ('.TableFinder::column($col).')' : '')] = $cell->shown();
            }
        }
        $this->askWhetherToUse($u, $crossed);
        if (($this->answers["row|{$u->id}"] ?? '') === 'skip') {
            $u->leftOut = true;
        }

        foreach (array_unique($t->fields) as $field) {
            $cells = $t->field($u->row, $field);
            if ($field === 'address') {
                $this->readAddress($u, $cells);

                continue;
            }
            foreach ($cells as $cell) {
                $isMoney = $field === 'amount' || in_array($field, Headings::MONEY[$t->kind], true);
                $use = self::answered($cell, $t->sheet->name, $this->answers) ?? $cell;
                if ($use->value === '') {
                    continue;
                }
                $reading = $this->readField($u, $field, $use);
                $key = $reading->key ?? "cell|{$t->sheet->name}!{$cell->at}";
                if ($isMoney && $cell->row === $u->row) {
                    $u->money[$field] = $reading->value;
                }
                if ($isMoney && $this->mergedOverRows($t, $cell)) {
                    $reading = Reading::ask('one amount is merged over several rows');
                } elseif (! $use->trusted()) {
                    $reading = Reading::ask($use->formulaState !== null && $use->formulaState !== Cell::OK ? $use->formulaState : "the cell shows an error ({$use->text()})");
                    $key = "cell|{$t->sheet->name}!{$cell->at}";
                }
                if ($reading->asks()) {
                    $u->ask($field, "{$t->heading($field)}: {$reading->why}", $key, $reading->options);

                    continue;
                }
                if ($reading->note) {
                    $u->notes[] = "{$t->heading($field)}: {$reading->note}";
                }
                if ($use->calculatedHere) {
                    $u->notes[] = "{$t->heading($field)}: the file had no stored value for this formula, worked out here";
                }
                $u->values[$field === 'paid_on' && ! str_contains((string) $reading->value, '-') ? 'status' : $field] ??= $reading->value;
            }
        }
        if ($t->kind === 'jobs' && isset($u->values['price'])) {
            $plain = Headings::plain($t->heading('price'));
            $u->values['price_basis'] = str_contains($plain, 'ex vat') ? 'net' : (str_contains($plain, 'inc vat') ? 'gross' : 'unstated');
        }
        if (isset($u->values['net'], $u->values['vat'], $u->values['gross']) && $u->values['net'] + $u->values['vat'] !== $u->values['gross']) {
            $u->ask('gross', sprintf('net %s and VAT %s make %s, not %s', ...array_map(fn ($p) => number_format($p / 100, 2),
                [$u->values['net'], $u->values['vat'], $u->values['net'] + $u->values['vat'], $u->values['gross']])));
        }
        $missing = array_filter(['number', 'customer', 'name', 'worker', 'worked_on', 'seconds'], fn ($f) => in_array($f, $t->fields, true)
            && ! isset($u->values[$f]) && ! array_any($u->asks, fn ($a) => $a['field'] === $f)
            && ! ($f === 'worker' && $t->kind === 'jobs'));
        foreach ($missing as $f) {
            $u->ask($f, "{$t->heading($f)} is empty");
        }
        if ($t->kind === 'customers' && array_keys($u->values) === ['name'] && ! $u->asks) {
            ($this->answers["row|{$u->id}"] ?? '') === 'import' ?: $u->ask('name', 'only a name: a customer, or a note under the table?', null, ['import' => 'a customer', 'skip' => 'not a customer']);
        }
    }

    private function askWhetherToUse(Unit $u, bool $crossed): void
    {
        $sheet = $u->table->sheet;
        $why = match (true) {
            $sheet->hidden => ['hidden-sheet', "the sheet \"{$sheet->name}\" is hidden"],
            isset($sheet->hiddenRows[$u->row]) => ['hidden-rows', 'the row is hidden in the workbook'],
            $crossed => ['crossed', 'the row is crossed out'],
            default => null,
        };
        if (! $why) {
            return;
        }
        $answer = $this->answers["$why[0]|{$sheet->name}"] ?? null;
        if ($answer === 'skip') {
            $u->leftOut = true;
        } elseif ($answer !== 'import') {
            $u->ask('row', $why[1], "$why[0]|{$sheet->name}", ['import' => 'use these rows', 'skip' => 'leave them out']);
        }
    }

    private function mergedOverRows(Table $t, Cell $c): bool
    {
        $m = $t->sheet->mergeAt($c->row, $c->col);

        return $m !== null && $m[2] > $m[0];
    }

    /** @param list<Cell> $cells */
    private function readAddress(Unit $u, array $cells): void
    {
        $parts = [];
        foreach ($cells as $cell) {
            $use = self::answered($cell, $u->table->sheet->name, $this->answers) ?? $cell;
            if (! $use->trusted()) {
                $u->ask('address', 'address: '.($use->isError() ? "the cell shows an error ({$use->text()})" : $use->formulaState), "cell|{$u->table->sheet->name}!{$cell->at}");
            }
            $parts[] = $use->text();
        }
        if ($parts = array_filter($parts, fn ($p) => $p !== '')) {
            $u->values['address'] = implode(', ', $parts);
        }
    }

    private function readField(Unit $u, string $field, Cell $c): Reading
    {
        $t = $u->table;
        if (in_array($field, self::DATES, true)) {
            return $this->readDate($t, $c);
        }

        return match ($field) {
            'amount' => ($m = Values::money($c))->asks() ? $m : $this->askAmount($u, $m),
            'net', 'vat', 'gross', 'price', 'rate' => Values::money($c),
            'seconds' => Values::hours($c),
            'number', 'job' => Values::number($c),
            'phone', 'mobile' => Values::phone($c),
            'email' => Values::email($c),
            'postcode' => Reading::ok(strtoupper($c->text())),
            'status' => Values::status($c, $t->kind, $this->answers),
            'paid_on' => match (true) {
                is_bool($c->value) || preg_match('~^(yes|no|y|n|paid|unpaid)$~i', $c->text()) === 1 => Values::status($c, 'invoices', $this->answers),
                $c->isNumber() && ! $c->isDate => Reading::ask("{$c->text()} could be an amount or a date"),
                default => $this->readDate($t, $c),
            },
            default => in_array($field, ['name', 'customer', 'worker', 'contact', 'role'], true) && mb_strlen($c->shown()) > 190
                ? Reading::ask('longer than 190 letters') : Reading::ok($c->shown()),
        };
    }

    private function askAmount(Unit $u, Reading $m): Reading
    {
        $u->money['amount'] = $m->value;
        $u->ask('amount', "\"{$u->table->heading('amount')}\" doesn't say whether VAT is inside", "amount|{$u->table->id()}", ['net' => 'without VAT', 'gross' => 'with VAT']);

        return $m;
    }

    private function readDate(Table $t, Cell $c): Reading
    {
        $key = $this->columnKey($t, $c->col);

        return Values::date($c, $key, Headings::dateOrder($t->headings[$c->col] ?? '') ?? $this->answers["order|$key"] ?? null, $this->suspicious[$t->id()][$c->col] ?? null);
    }

    // ---- customers and staff -------------------------------------------------------------------------------------

    /** @param list<Unit> $units */
    private function placePeople(string $kind, array $units): void
    {
        foreach ($units as $u) {
            $name = $u->values['name'] ?? null;
            if ($name === null) {
                continue;
            }
            $answer = $this->answers["row|{$u->id}"] ?? null;
            if (! $u->asks && ! $u->leftOut) {
                $kind === 'customers' ? $this->placeCustomer($u, $answer) : $this->placeStaff($u, $answer);
            }
            if ($u->into !== null) {
                $this->addAlias($kind, $u);
            } else {
                $this->people[$kind][] = ['ref' => "row:{$u->id}", 'name' => $name, 'keys' => [Names::key($name)], 'fields' => $u->values,
                    'open' => $u->status() === Unit::IMPORTED ? null : $u->place(), 'where' => $u->place()];
            }
        }
    }

    private function addAlias(string $kind, Unit $u): void
    {
        foreach ($this->people[$kind] as &$p) {
            if ($p['ref'] === $u->into) {
                $p['keys'][] = Names::key($u->values['name']);
                $p['fields'] += $u->fills;
            }
        }
    }

    private function placeCustomer(Unit $u, ?string $answer): void
    {
        $same = $close = $shared = $merge = [];
        $key = Names::key($u->values['name']);
        foreach ($this->people['customers'] as $p) {
            $isSame = in_array($key, $p['keys'], true);
            $isClose = ! $isSame && Names::close($u->values['name'], $p['name']);
            // Most pairs share nothing at all; only the others are worth a full comparison.
            if (! $isSame && ! $isClose && ! array_intersect($this->reachedBy($u->values), $this->reachedBy($p['fields']))) {
                continue;
            }
            [$agree, $differ] = $this->compare($u->values, $p['fields']);
            if (($isSame || $isClose) && $agree && ! $differ) {
                $merge[] = $p + ['because' => 'the same '.implode(' and ', $agree).($isSame ? ' and name' : ", and \"{$u->values['name']}\" is close to \"{$p['name']}\"")];
            } elseif ($isSame && $this->identical($u->values, $p)) {
                $merge[] = $p + ['because' => 'all fields are the same'];
            } elseif ($isSame) {
                $same[] = $p;
            } elseif ($isClose && ! (in_array('postcode', $differ, true) && array_intersect(['phone', 'mobile'], $differ) && ! $agree)) {
                $close[] = $p;
            } elseif (array_intersect($agree, ['phone', 'email']) && ! $isClose) {
                $shared[] = $p;
            }
        }
        $all = [...$merge, ...$same, ...$close, ...$shared];
        if ($answer === 'import') {
            return;
        }
        if ($answer !== null && str_starts_with($answer, 'merge:') && ($p = array_find($all, fn ($p) => $p['ref'] === substr($answer, 6)))) {
            $this->merge($u, $p, 'you said it is the same customer');

            return;
        }
        if (count($merge) === 1 && ! $same && $merge[0]['open'] === null) {
            $this->merge($u, $merge[0], $merge[0]['because']);
        } elseif ($all) {
            $what = $merge || $same ? 'the same name as' : ($close ? 'a name close to' : 'the same phone or email as');
            $u->ask('name', "$what ".implode(' and ', array_map(fn ($p) => "\"{$p['name']}\" ({$p['where']})", $all)).': the same customer?', null, $this->choices($all));
        }
    }

    /** @return list<string> phone numbers and email, as compare() looks at them */
    private function reachedBy(array $r): array
    {
        $found = [];
        foreach (['phone', 'mobile'] as $f) {
            if (isset($r[$f])) {
                $found[] = $r[$f];
            }
        }
        if (isset($r['email'])) {
            $found[] = strtoupper($r['email']);
        }

        return $found;
    }

    /** @return array{0: list<string>, 1: list<string>} what agrees, what differs */
    private function compare(array $a, array $b): array
    {
        $agree = $differ = [];
        $phones = fn (array $r) => array_filter([$r['phone'] ?? null, $r['mobile'] ?? null]);
        $sharedPhone = array_intersect($phones($a), $phones($b));
        if ($sharedPhone) {
            $agree[] = 'phone';
        }
        foreach (['phone', 'mobile'] as $f) {
            if (isset($a[$f], $b[$f]) && $a[$f] !== $b[$f]) {
                $differ[] = $f;
            }
        }
        foreach (['email', 'postcode'] as $f) {
            if (isset($a[$f], $b[$f])) {
                $equal = Names::postcode($a[$f]) === Names::postcode($b[$f]);
                if (! $equal) {
                    $differ[] = $f;
                } elseif ($f === 'email' || (isset($a['address'], $b['address']) && Names::key($a['address']) === Names::key($b['address']))) {
                    $agree[] = $f === 'email' ? 'email' : 'address';
                }
            }
        }

        return [$agree, $differ];
    }

    /** All fields equal and at least one besides the name; for a record already in the app, all fields this row has. */
    private function identical(array $values, array $p): bool
    {
        $fields = $p['fields'];
        $names = ['contact', 'phone', 'mobile', 'email', 'address', 'postcode', 'notes', 'role', 'rate'];
        $mine = array_intersect_key($values, array_flip($names));
        $theirs = array_filter(array_intersect_key($fields, array_flip($names)), fn ($v) => $v !== null);
        if (str_starts_with($p['ref'], 'db:')) {
            $theirs = array_intersect_key($theirs, $mine);
        }
        ksort($mine);
        ksort($theirs);

        return $mine !== [] && $mine === $theirs;
    }

    private function merge(Unit $u, array $p, string $because): void
    {
        $u->into = $p['ref'];
        $u->because = $because;
        foreach (['contact', 'phone', 'mobile', 'email', 'address', 'postcode', 'notes'] as $f) {
            if (isset($u->values[$f]) && ! isset($p['fields'][$f])) {
                $u->fills[$f] = $u->values[$f];
                $u->notes[] = "$f filled in on the kept record";
            }
        }
    }

    private function placeStaff(Unit $u, ?string $answer): void
    {
        $key = Names::key($u->values['name']);
        $like = array_values(array_filter($this->people['staff'], fn ($p) => in_array($key, $p['keys'], true) || Names::close($u->values['name'], $p['name'])));
        if ($answer === 'import' || ! $like) {
            return;
        }
        if (count($like) === 1 && in_array($key, $like[0]['keys'], true) && str_starts_with($like[0]['ref'], 'db:') && $this->identical($u->values, $like[0])) {
            $u->into = $like[0]['ref'];
            $u->because = 'already here';
        } elseif ($p = array_find($like, fn ($p) => $answer === "merge:{$p['ref']}")) {
            $u->into = $p['ref'];
            $u->because = 'you said it is the same person';
        } else {
            $u->ask('name', 'a name like '.implode(' and ', array_map(fn ($p) => "\"{$p['name']}\" ({$p['where']})", $like)).': the same person?', null, $this->choices($like));
        }
    }

    private function choices(array $people): array
    {
        $options = [];
        foreach ($people as $p) {
            if ($p['open'] === null) {
                $options["merge:{$p['ref']}"] = "the same as {$p['name']} ({$p['where']})";
            }
        }

        return $options + ['import' => 'a different one, add it', 'skip' => 'leave this row out'];
    }

    /** A name written on a job, quote, invoice or hours row. */
    private function linkPerson(Unit $u, string $field): void
    {
        $name = $u->values[$field] ?? null;
        unset($u->values[$field]);
        if ($name === null || $u->leftOut) {
            return;
        }
        $kind = self::LINKS[$field];
        $one = $kind === 'customers' ? 'customer' : 'staff member';
        $key = Names::key($name);
        $question = "$one|$key";
        $answer = $this->answers[$question] ?? null;
        $same = $close = [];
        $near = $this->near($kind, $name);
        foreach ($this->people[$kind] as $i => $p) {
            if (in_array($key, $p['keys'], true)) {
                $same[] = $p;
            } elseif (isset($near[$i])) {
                $close[] = $p;
            }
        }
        $chosen = array_find([...$same, ...$close], fn ($p) => $p['ref'] === $answer);
        if ($chosen || count($same) === 1) {
            $chosen ??= $same[0];
            if ($chosen['open'] !== null) {
                $u->ask($field, "waits for the $one \"$name\" ({$chosen['open']})", "wait|{$chosen['open']}");
            } else {
                $u->links[$field] = $chosen['ref'];
            }
        } elseif ($same || ($close && $answer !== 'new')) {
            $people = $same ?: $close;
            $options = [];
            foreach ($people as $p) {
                $options[$p['ref']] = "{$p['name']} ({$p['where']})";
            }
            $u->ask($field, "\"$name\" could be ".implode(' or ', $options), $question, $options + ($same ? [] : ['new' => "a new $one"]));
        } else {
            $ref = "new:$kind:$key";
            $u->links[$field] = $ref;
            $list = $kind === 'customers' ? 'newCustomers' : 'newStaff';
            $this->plan->$list[$key] = $name;
            $this->people[$kind][] = ['ref' => $ref, 'name' => $name, 'keys' => [$key], 'fields' => ['name' => $name], 'open' => null, 'where' => $u->place()];
        }
    }

    /** @var array<string, array{upTo:int, near:array<int, true>}> */
    private array $compared = [];

    /** Which people have a close name. People are only ever added, so each spelling is compared with each of them once. @return array<int, true> */
    private function near(string $kind, string $name): array
    {
        $c = &$this->compared["$kind|$name"];
        $c ??= ['upTo' => 0, 'near' => []];
        for ($n = count($this->people[$kind]); $c['upTo'] < $n; $c['upTo']++) {
            if (Names::close($name, $this->people[$kind][$c['upTo']]['name'])) {
                $c['near'][$c['upTo']] = true;
            }
        }

        return $c['near'];
    }

    // ---- jobs, quotes, invoices, hours ---------------------------------------------------------------------------

    /** @var array<string, array{ref:string, open:?string}> job number => where it is */
    private array $jobs = [];

    private function linkJob(Unit $u): void
    {
        $number = $u->values['job'] ?? null;
        unset($u->values['job']);
        if ($number === null || $u->leftOut) {
            return;
        }
        $number = (string) $number;
        $job = $this->jobs[$number] ?? null;
        if ($job === null) {
            $tail = fn (string $n) => ltrim(preg_replace('~\D~', '', $n), '0');
            $near = array_values(array_filter(array_map(strval(...), array_keys($this->jobs)), fn (string $n) => $tail($n) !== '' && $tail($n) === $tail($number)));
            $u->ask('job', "there is no job $number".($near ? ', only '.implode(' and ', $near) : ''), $this->cellKey($u, 'job'));
        } elseif ($job['open'] !== null) {
            $u->ask('job', "waits for job $number ({$job['open']})", "wait|{$job['open']}");
        } else {
            $u->links['job'] = $job['ref'];
        }
    }

    private function cellKey(Unit $u, string $field): string
    {
        $cell = $u->table->field($u->row, $field)[0] ?? null;

        return $cell ? "cell|{$u->table->sheet->name}!{$cell->at}" : "row|{$u->id}";
    }

    /** @param list<Unit> $units */
    private function placeNumbered(string $kind, array $units): void
    {
        $groups = [];
        foreach ($units as $u) {
            $this->linkPerson($u, 'customer');
            if ($kind === 'jobs') {
                $this->linkPerson($u, 'worker');
            } else {
                $this->linkJob($u);
            }
            if (isset($u->values['number']) && ! $u->leftOut) {
                $groups[(string) $u->values['number']][] = $u;
            }
        }
        $here = [];
        foreach ($this->known->$kind as $id => $row) {
            $here[(string) $row['number']] = $row + ['id' => $id];
        }
        foreach ($groups as $number => $group) {
            $first = $group[0];
            if (count($group) > 1) {
                $equal = array_all($group, fn (Unit $u) => ! $u->asks && $this->sameRecord($u, $first->values, $first->links));
                foreach ($group as $i => $u) {
                    if (! $equal) {
                        $others = implode(', ', array_map(fn (Unit $o) => $o->place(), array_filter($group, fn ($o) => $o !== $u)));
                        $u->ask('number', "$number is also on $others and the rows are not the same", null, ['skip' => 'leave this row out']);
                    } elseif ($i > 0) {
                        $u->into = $first->ref();
                        $u->because = "the same as {$first->place()}, every field";
                    }
                }
            }
            if ($record = $here[(string) $number] ?? null) {
                $links = array_intersect_key($record, self::LINKS);
                foreach ($group as $u) {
                    if ($u->asks) {
                        continue;
                    }
                    if ($this->sameRecord($u, $record, $links)) {
                        $u->into = "db:{$record['id']}";
                        $u->because = 'already here with the same values';
                    } else {
                        $u->ask('number', "$number is already in the app with other values", null, ['skip' => 'keep the one in the app']);
                    }
                }
            }
        }
        if ($kind === 'jobs') {
            foreach ($here as $number => $row) {
                $this->jobs[$number] = ['ref' => "db:{$row['id']}", 'open' => null];
            }
            foreach ($groups as $number => $group) {
                $open = array_find($group, fn (Unit $u) => $u->status() === Unit::NEEDS_YOU);
                $this->jobs[$number] = ['ref' => $group[0]->ref(), 'open' => $open?->place()];
            }
        }
    }

    private function sameRecord(Unit $u, array $values, array $links): bool
    {
        $fields = array_unique(array_diff(array_values(array_diff($u->table->fields, ['amount'])), array_keys(self::LINKS)));
        foreach ([...$fields, 'status'] as $f) {
            if (($u->values[$f] ?? null) !== ($values[$f] ?? null)) {
                return false;
            }
        }

        return array_all(self::LINKS, fn ($_, $f) => ($u->links[$f] ?? null) === ($links[$f] ?? null));
    }

    /** @param list<Unit> $units */
    private function placeHours(array $units): void
    {
        $signature = fn (array $v, array $l) => implode('|', [$l['worker'] ?? '', $v['worked_on'], $v['seconds'], $l['job'] ?? '']);
        $here = [];
        foreach ($this->known->hours as $id => $row) {
            $here[$signature($row, $row)][] = $id;
        }
        $seen = [];
        foreach ($units as $u) {
            $this->linkPerson($u, 'worker');
            $this->linkJob($u);
            if ($u->asks || $u->leftOut) {
                continue;
            }
            $s = $signature($u->values, $u->links);
            $seen[$s][] = $u;
            $n = count($seen[$s]);
            if (isset($here[$s][$n - 1])) {
                $u->into = 'db:'.$here[$s][$n - 1];
                $u->because = 'already here from an earlier import';
            } elseif ($n > 1 && ($this->answers["row|{$u->id}"] ?? '') !== 'import') {
                $u->ask('row', "the same person, day, job and hours as {$seen[$s][0]->place()}: a second visit or typed twice?", null,
                    ['import' => 'a second visit, add it', 'skip' => 'typed twice, leave it out']);
            }
        }
    }
}
