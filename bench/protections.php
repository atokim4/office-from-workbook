<?php

/**
 * Takes one protection out of the import at a time and expects a test to fail. A protection nobody would miss is
 * either not tested or not needed.
 *
 *   php bench/protections.php <shard> <shards> <database> [words in the name]     works in a copy of the project, never in the original
 */
[$_, $shard, $shards, $database] = $argv;
$only = $argv[4] ?? '';

$cuts = [
    // name, file, what to look for, what to put there, the tests that should notice
    ['cells are counted', 'Plan', 'count($seen) !== $this->cells ||', 'false &&', 'LedgerTest'],
    ['money per sheet is added up', 'Plan', '$m[\'source\'] !== $m[\'imported\']', '$m[\'source\'] === null && $m[\'imported\']', 'LedgerTest'],
    ['stored money is read back', 'ImportService', '$sums[$c] !== $expected', 'false', 'PracticeTest'],
    ['stored rows are counted', 'ImportService', '$count !== count($new) || array_diff_key($new, $ids)', 'false', 'LedgerTest'],
    ['one transaction', 'ImportService', 'return DB::transaction(function () use ($work) {', 'return value(function () use ($work) {', 'PracticeTest'],
    ['the same file is recognised at upload', 'ImportService', 'if ($earlier) {', 'if (false) {', 'PracticeTest'],
    ['the same file is recognised at import', 'ImportService', "if (DB::table('imports')->where('file_hash', \$import->file_hash)", "if (false && DB::table('imports')->where('file_hash', \$import->file_hash)", 'PracticeTest'],
    ['the preview must still be true', 'ImportService', '! hash_equals($plan->digest(), $digest)', 'false', 'RulesTest'],
    ['undo looks for edits', 'ImportService', "->where('version', '>', 1)", "->where('version', '>', 999)", 'RulesTest'],
    ['undo looks for newer records', 'ImportService', '$found[] = $label($from, $r)', '$_ = $label($from, $r)', 'RulesTest'],
    ['undo looks for later merges', 'ImportService', '$found[] = "rows of the later import', '$_ = "rows of the later import', 'RulesTest'],
    ['undo empties what was filled', 'ImportService', '->update([$f->field => null]);', '->count();', 'PracticeTest|RulesTest'],
    ['fills only empty fields', 'ImportService', '->whereNull($field)->update', '->update', 'LedgerTest'],
    ['formulas are worked out again', 'WorkbookReader', 'return $same', 'return true', 'PracticeTest'],
    ['error values ask', 'Cell', 'return ! $this->isError() && ', 'return ', 'PracticeTest'],
    ['other workbooks ask', 'WorkbookReader', "'the formula reads another workbook'", 'Cell::OK', 'PracticeTest'],
    ['changing formulas ask', 'WorkbookReader', "'the formula gives a new value every time the workbook is opened'", 'Cell::OK', 'PracticeTest'],
    ['1904 calendar', 'WorkbookReader', '$book->getExcelCalendar() === Date::CALENDAR_MAC_1904', 'false', 'PracticeTest'],
    ['two readings of a date ask', 'Values', 'if ($dmy && $mdy && $dmy !== $mdy) {', 'if (false) {', 'PracticeTest'],
    ['year first with two digits asks', 'Values', 'if ($ymd && ($dmy || $mdy)', 'if (false && ($dmy || $mdy)', 'PracticeTest'],
    ['columns Excel turned round ask', 'Planner', '$real >= 4 && ! $late && $dayFirst', 'false', 'PracticeTest'],
    ['unlikely years ask', 'Values', '$y >= self::FIRST_YEAR &&', 'true &&', 'PracticeTest'],
    ['negative amounts ask', 'Values', 'if ($c->value < 0) {', 'if (false) {', 'PracticeTest'],
    ['other currencies ask', 'Values', "~[\$€¥]|\\b(USD|EUR)\\b~u", '~\\bnever\\b~u', 'PracticeTest'],
    ['percentages ask', 'Values', "if (str_contains(\$c->format, '%')) {", 'if (false) {', 'PracticeTest'],
    ['parts of a penny ask', 'Values', 'if (! $showsTwo) {', 'if (false) {', 'PracticeTest'],
    ['net + VAT = gross', 'Planner', "\$u->values['net'] + \$u->values['vat'] !== \$u->values['gross']", 'false', 'PracticeTest'],
    ['an amount merged over rows asks', 'Planner', '$isMoney && $this->mergedOverRows($t, $cell)', 'false', 'PracticeTest'],
    ['amount without VAT wording asks', 'Planner', "default => 'amount',", "default => 'net',", 'PracticeTest'],
    ['same name alone never merges', 'Planner', '($isSame || $isClose) && $agree && ! $differ', '($isSame || $isClose) && ($agree || $isSame) && ! $differ', 'PracticeTest'],
    ['a difference stops a merge', 'Planner', '($isSame || $isClose) && $agree && ! $differ', '($isSame || $isClose) && $agree', 'PracticeTest'],
    ['a close name in the list asks', 'Planner', '                $close[] = $p;
            } elseif (array_intersect($agree', '                $_ = $p;
            } elseif (array_intersect($agree', 'PracticeTest'],
    ['a shared phone asks', 'Planner', '$shared[] = $p;', '$_ = $p;', 'PracticeTest'],
    ['a close name on a job asks', 'Planner', '($close && $answer !== \'new\')', 'false', 'PracticeTest'],
    ['two customers with one name ask', 'Planner', 'if ($chosen || count($same) === 1) {', 'if ($chosen || $same) {', 'PracticeTest'],
    ['rows wait for an open customer', 'Planner', "if (\$chosen['open'] !== null) {", 'if (false) {', 'PracticeTest'],
    ['rows wait for an open job', 'Planner', "} elseif (\$job['open'] !== null) {", '} elseif (false) {', 'PracticeTest'],
    ['a slip in a word is close', 'Names', 'if ($distance <= ($length >= 9 ? 2 : 1)) {', 'if (false) {', 'PracticeTest|NamesTest'],
    ['swapped letters are close', 'Names', 'return $distance === 2 &&', 'return false &&', 'NamesTest'],
    ['initials are close', 'Names', 'return self::initials($x, $y) || self::initials($y, $x);', 'return false;', 'NamesTest'],
    ['words of a note alone are not a firm', 'TableFinder', 'count($own) === 1 && preg_match(self::LONE_NOTE', 'false && preg_match(self::LONE_NOTE', 'LedgerTest'],
    ['a firm named like a note is a customer', 'TableFinder', '(count($own) === 1 && preg_match(self::LONE_NOTE', '(true && preg_match(self::LONE_NOTE', 'LedgerTest'],
    ['routes are closed to workers', '../Office/Access', "\$this->role === 'owner' ?: throw", 'true ?: throw', 'RoutesTest'],
    ['the office is closed to workers', '../Office/Access', "in_array(\$this->role, ['owner', 'office'], true) ?: throw", 'true ?: throw', 'RoutesTest'],
    ['a worker sees only their own', '../Office/Access', '=> $q->where("$table.staff_id", $this->staffId)', '=> $q', 'RoutesTest'],
    ['invoice numbers wait for each other', '../Office/Numbers', "->where('name', \$series)->lockForUpdate()", "->where('name', \$series)", 'InvoicingTest'],
    ['numbers the workbook used are stepped over', '../Office/Numbers', "while (DB::table(\$table)->where('number', \$number)->exists());", 'while (false);', 'FlowTest'],
    ['a quote makes one job', '../Office/Work', 'if ($q->job_id !== null) {', 'if (false) {', 'FlowTest'],
    ['a declined quote makes none', '../Office/Work', "if (\$q->status === 'declined') {", 'if (false) {', 'FlowTest'],
    ['a draft can not be called paid', '../Office/Records', "if (\$table === 'invoices' && isset(\$changes['status'])", 'if (false && isset($changes[\'status\'])', 'FlowTest'],
    ['issued lines stay', '../Office/Invoicing', 'return $invoice->number === null ? $invoice : throw', 'return true ? $invoice : throw', 'FlowTest'],
    ['a stale draft can not overwrite', '../Office/Invoicing', 'if ((int) $old->version !== $version) {', 'if (false) {', 'FlowTest'],
    ['search stays inside a worker\'s columns', '../Http/Controllers/OfficeController', 'array_filter(self::SEARCHED[$list], $open)', 'self::SEARCHED[$list]', 'FlowTest'],
    ['filters stay inside a worker\'s columns', '../Http/Controllers/OfficeController', 'self::FILTERS[$list], true) && $open($c)', 'self::FILTERS[$list], true)', 'FlowTest'],
    ['search signs are plain letters', '../Http/Controllers/OfficeController', "addcslashes(\$word, '%_\\\\')", '$word', 'FlowTest'],
    ['credited invoices are not owed', '../Office/Overview', '->whereNotExists(fn ($q) => $q->from(\'invoices as c\')', '->whereExists(fn ($q) => $q->from(\'invoices as c\')', 'FlowTest'],
    ['a worker\'s login needs a person', '../Http/Controllers/LoginsController', "\$user->role === 'worker' && \$user->staff_id === null", 'false', 'FlowTest'],
    ['the owner stays owner', '../Http/Controllers/LoginsController', "\$user->id === \$request->user()->id && \$user->role !== 'owner'", 'false', 'FlowTest'],
    ['nobody removes their own login', '../Http/Controllers/LoginsController', 'if ($id === $request->user()->id) {', 'if (false) {', 'FlowTest'],
    ['a changed login is signed out', '../Http/Controllers/LoginsController', '$signOut && $this->signOut($user->id);', '', 'FlowTest'],
    ['undo looks for logins', 'ImportService', '$found[] = "the login of', '$_ = "the login of', 'FlowTest'],
    ['guessing passwords is slowed', '../Http/Controllers/SessionController', 'RateLimiter::tooManyAttempts($key, 5)', 'false', 'FlowTest'],
    ['issued invoices are locked', '../Office/Records', 'if ($locked && ', 'if (false && ', 'InvoicingTest'],
    ['an old screen can not overwrite', '../Office/Records', "if ((int) \$old['version'] !== \$version) {", 'if (false) {', 'InvoicingTest'],
    ['numbers in names keep them apart', 'Names', 'if ($dx && $dy && $dx !== $dy) {', 'if (false) {', 'NamesTest'],
    ['repeated numbers that differ ask', 'Planner', 'if (! $equal) {', 'if (false) {', 'PracticeTest'],
    ['a number in the app with other values asks', 'Planner', 'if ($this->sameRecord($u, $record, $links)) {', 'if (true) {', 'RulesTest'],
    ['repeated hours ask', 'Planner', '} elseif ($n > 1 && (', '} elseif (false && (', 'PracticeTest'],
    ['hidden rows ask', 'Planner', 'isset($sheet->hiddenRows[$u->row]) =>', 'false =>', 'PracticeTest'],
    ['hidden sheets ask', 'Planner', '$sheet->hidden => [', 'false => [', 'PracticeTest'],
    ['crossed-out rows ask', 'Planner', '$crossed => [', 'false => [', 'PracticeTest'],
    ['a lone name asks', 'Planner', "array_keys(\$u->values) === ['name'] && ! \$u->asks", 'false', 'PracticeTest'],
    ['totals are not records', 'TableFinder', "return 'totals row';", 'return null;', 'PracticeTest'],
    ['notes are not records', 'TableFinder', "return 'note';
        }

        return null;", "return null;
        }

        return null;", 'LedgerTest'],
    ['printed totals are checked', 'TableFinder', '$value->asks() || ! in_array($value->value, [$sum, $sinceLast], true)', 'false', 'RulesTest'],
    ['unknown columns are kept', 'Planner', "\$u->extra[\$heading.(isset", "\$dropped[\$heading.(isset", 'PracticeTest'],
    ['phone zeros come back', 'Values', "return Reading::ok('0'.\$digits, ", 'return Reading::ok($digits, ', 'PracticeTest'],
    ['format zeros are kept', 'Values', "preg_match('~^0{2,}\$~', \$c->format)", 'false', 'PracticeTest'],
    ['macros are refused', 'PackageCheck', 'vbaProject|', 'never|', 'RulesTest'],
    ['document types are refused', 'PackageCheck', '$isXml && preg_match', 'false && preg_match', 'RulesTest'],
    ['UTF-16 does not hide one', 'PackageCheck', 'str_replace("\0", \'\', $tail.$chunk)', '$tail.$chunk', 'RulesTest'],
    ['unpacked size is limited', 'PackageCheck', '$unpacked > self::MAX_UNPACKED', 'false', 'RulesTest'],
    ['empty cells are limited too', 'PackageCheck', '$markup > self::MAX_MARKUP', 'false', 'RulesTest'],
    ['cells are counted before the file is opened', 'PackageCheck', '$filled > WorkbookReader::MAX_CELLS', 'false', 'RulesTest'],
    ['one import at a time', 'ImportService', "DB::table('import_gate')->where('id', 1)->lockForUpdate()->first();", '', 'RaceTest'],
    ['number of parts is limited', 'PackageCheck', '$zip->numFiles > self::MAX_PARTS', 'false', 'RulesTest'],
    ['demo: only signed cookies open a copy', '../Demo/Visitors', 'if (! hash_equals($this->sign($m[1]), $m[2])) {', 'if (false) {', 'DemoTest'],
    ['demo: a cookie is never a path', '../Demo/Visitors', '~\\A([a-f0-9]{32})\\.([a-f0-9]{64})\\z~', '~^(.+)\\.([a-f0-9]{64})$~', 'DemoTest'],
    ['demo: each visitor has a database', '../Http/Middleware/DemoVisitor', '"$visitors->folder/office.sqlite"', "config('demo.folder').'/template.sqlite'", 'DemoTest'],
    ['demo: each visitor has a folder for files', '../Http/Middleware/DemoVisitor', "'filesystems.disks.local.root' =>", "'unused' =>", 'DemoTest'],
    ['demo: no uploads', '../Http/Controllers/ImportController', "Demo::closed('This demo takes", "strlen('This demo takes", 'DemoTest'],
    ['demo: logins stay', '../Http/Controllers/LoginsController', "Demo::closed(self::FIXED);\n\n        return response()", 'return response()', 'DemoTest'],
    ['demo: no password sign-in', '../Http/Controllers/SessionController', "Demo::closed('This demo has", "strlen('This demo has", 'DemoTest'],
    ['demo: copies are counted', '../Demo/Visitors', '$over <= 0', 'true', 'DemoTest'],
    ['demo: recent copies stay', '../Demo/Visitors', "\$last < time() - config('demo.idle') &&", '', 'DemoTest'],
    ['demo: a copy at work stays', '../Demo/Visitors', '! flock($lock, LOCK_EX | LOCK_NB)', 'false', 'DemoTest'],
    ['demo: a copy has a size limit', '../Http/Middleware/DemoVisitor', '$visitors->isFull()', 'false', 'DemoTest'],
    ['demo: pages without a copy reach no data', '../Http/Middleware/DemoVisitor', "'database.connections.sqlite.database' => ':memory:'", "'database.connections.sqlite.database' => config('demo.folder').'/template.sqlite'", 'DemoTest'],
];

$env = 'DB_IS_MIGRATED=1 DB_DATABASE='.escapeshellarg($database).' ';
$missed = 0;
foreach ($cuts as $i => [$name, $class, $old, $new, $filter]) {
    if ($i % (int) $shards !== (int) $shard || ! str_contains($name, $only)) {
        continue;
    }
    $file = getcwd()."/app/Import/$class.php";
    $code = file_get_contents($file);
    if (substr_count($code, $old) < 1) {
        echo "NOT FOUND  $name\n";
        $missed++;

        continue;
    }
    file_put_contents($file, preg_replace('~'.preg_quote($old, '~').'~', strtr($new, ['\\' => '\\\\', '$' => '\\$']), $code, 1));
    $out = [];
    exec($env.escapeshellarg(PHP_BINARY).' -d memory_limit=512M vendor/bin/phpunit --no-progress --stop-on-defect --filter '.escapeshellarg($filter).' 2>&1', $out, $exit);
    file_put_contents($file, $code);
    preg_match('~"test":"[^"]*?::(\w+)~', implode("\n", $out), $m);
    $died = ! $m && $exit !== 0;
    $missed += (int) ($exit === 0 || $died);
    printf("%-10s %s%s\n", $exit === 0 ? 'MISSED' : ($died ? 'CRASH' : 'noticed'), $name, $m ? "  <- $m[1]" : ($died ? '  '.implode(' ', array_slice($out, 0, 3)) : ''));
}
exit($missed ? 1 : 0);
