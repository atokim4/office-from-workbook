<?php

namespace Tests\Import;

use App\Import\ImportService;
use App\Import\Plan;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

abstract class ImportCase extends TestCase
{
    // Real commits, not a wrapping test transaction: undo and rollback have to be seen for what they are.
    use DatabaseTruncation;

    protected array $exceptTables = ['migrations', 'import_gate'];

    protected ImportService $service;

    protected function setUp(): void
    {
        // bench/protections.php migrates its database once itself; the tables are still emptied before each test.
        \Illuminate\Foundation\Testing\RefreshDatabaseState::$migrated = \Illuminate\Foundation\Testing\RefreshDatabaseState::$migrated || getenv('DB_IS_MIGRATED') === '1';
        parent::setUp();
        // One folder per database, because the test classes run side by side.
        $root = storage_path('framework/testing/'.DB::getDatabaseName());
        Storage::set('local', Storage::build(['driver' => 'local', 'root' => $root, 'throw' => true]));
        $this->service = new ImportService;
    }

    protected static function book(string $name): string
    {
        return base_path("practice/books/$name.xlsx");
    }

    protected static function key(string $name): array
    {
        return json_decode(file_get_contents(base_path("practice/books/$name.json")), true);
    }

    /** @return array{0:int, 1:Plan} */
    protected function import(string $path, array $answers = []): array
    {
        $id = $this->service->upload($path, basename($path))['id'];

        return [$id, $this->service->commit($id, $this->service->preview($id, $answers)->digest(), $answers)];
    }

    /** The same workbook content in a file with other bytes, as after "save" in Excel. */
    protected function savedAgain(string $path): string
    {
        $copy = tempnam(sys_get_temp_dir(), 'book');
        copy($path, $copy);
        $zip = new \ZipArchive;
        $zip->open($copy);
        $zip->addFromString('docProps/custom.txt', uniqid('', true));
        $zip->close();

        return $copy;
    }

    /** Every record in the app, for before and after comparisons. */
    protected static function records(): array
    {
        $all = [];
        foreach (ImportService::TABLES as $table) {
            $all[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        }

        return $all;
    }

    /** A trigger that damages an import from inside the database, written for both databases the tests run on. */
    protected static function sabotage(string $name, string $mysql, string $sqlite): void
    {
        DB::unprepared("CREATE TRIGGER $name ".(DB::getDriverName() === 'sqlite' ? $sqlite : $mysql));
    }

    /** A workbook made on the spot: sheet name => rows of plain values. */
    protected function make(array $sheets): string
    {
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $book->removeSheetByIndex(0);
        foreach ($sheets as $name => $rows) {
            $book->addSheet($ws = new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet($book, $name));
            foreach ($rows as $r => $cells) {
                foreach ($cells as $c => $v) {
                    if ($v !== null) {
                        $ws->setCellValueExplicit([$c + 1, $r + 1], $v, is_string($v) ? 's' : 'n');
                    }
                }
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'book');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);

        return $path;
    }
}
