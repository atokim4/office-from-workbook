<?php

namespace Tests\Import;

use App\Import\ImportService;
use App\Import\RefusedFile;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\KeyCheck;

/** Gate 1: six practice workbooks with answer keys. */
class PracticeTest extends ImportCase
{
    public static function books(): array
    {
        $names = ['1-tidy', '2-names', '3-dates', '4-money', '5-layout', '6-repeats'];

        return array_combine($names, array_map(fn ($n) => [$n], $names));
    }

    #[DataProvider('books')]
    public function test_every_row_ends_where_the_key_says(string $name): void
    {
        [$id, $plan] = $this->import(self::book($name));

        $this->assertSame([], KeyCheck::run($id, self::key($name)));
        $n = $plan->counts();
        $this->assertSame($n['rows'], $n['imported'] + $n['merged'] + $n['needs_you'] + $n['left_out']);
        $this->assertSame($n['rows'], DB::table('import_rows')->count());
    }

    #[DataProvider('books')]
    public function test_the_same_content_in_a_new_file_changes_no_record(string $name): void
    {
        [$first] = $this->import(self::book($name));
        $before = self::records();
        [$second] = $this->import($this->savedAgain(self::book($name)));

        $this->assertNotSame($first, $second);
        $this->assertSame($before, self::records());
        $done = fn (int $id) => DB::table('import_rows')->where('import_id', $id)->whereIn('status', ['imported', 'merged'])->orderBy('id')->pluck('record_id', 'unit')->all();
        $this->assertSame($done($first), $done($second));
        $this->assertSame(0, DB::table('import_rows')->where('import_id', $second)->where('status', 'imported')->count());
    }

    #[DataProvider('books')]
    public function test_undo_leaves_the_records_as_they_were(string $name): void
    {
        // Something is already there: records added by hand, and another workbook. The customer is one that book 2 fills in.
        $this->import($this->make(['Mine' => [['Customer', 'Phone'], ['Vantage Lettings', '07700 900117'], ['Unrelated Bakery', '01632 960199']]]));
        DB::table('customers')->insert(['name' => 'Added By Hand', 'phone' => '01632960198']);
        $before = self::records();
        [$id] = $this->import(self::book($name));
        $this->assertNotEquals($before, self::records());

        $this->service->undo($id);

        $this->assertSame($before, self::records());
        [$again] = $this->import(self::book($name));
        $this->assertGreaterThan($id, $again);
    }

    public function test_the_very_same_file_points_at_its_first_import(): void
    {
        [$id] = $this->import(self::book('1-tidy'));

        $this->assertSame(['id' => $id, 'already' => true], $this->service->upload(self::book('1-tidy'), 'renamed.xlsx'));
    }

    public function test_one_file_previewed_twice_is_imported_once(): void
    {
        $a = $this->service->upload(self::book('1-tidy'), 'a.xlsx')['id'];
        $b = $this->service->upload(self::book('1-tidy'), 'a.xlsx')['id'];
        $digest = $this->service->preview($a)->digest();
        $this->service->commit($a, $digest);

        $this->expectExceptionObject(new RefusedFile('This file has been imported already.'));
        $this->service->commit($b, $digest);
    }

    public function test_a_failure_half_way_leaves_nothing(): void
    {
        $before = self::records();
        // The last table to be written refuses its last row.
        self::sabotage('stop_it', "BEFORE INSERT ON invoices FOR EACH ROW IF NEW.number = 'INV-520' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'stopped'; END IF",
            "BEFORE INSERT ON invoices WHEN NEW.number = 'INV-520' BEGIN SELECT RAISE(ABORT, 'stopped'); END");
        try {
            $this->import(self::book('1-tidy'));
            $this->fail('The import should have failed.');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertStringContainsString('stopped', $e->getMessage());
        } finally {
            DB::unprepared('DROP TRIGGER stop_it');
        }
        $this->assertSame($before, self::records());
        $this->assertSame(0, DB::table('import_rows')->count());
        $this->assertSame('preview', DB::table('imports')->value('state'));
    }

    public function test_money_changed_on_its_way_to_the_database_cancels_the_import(): void
    {
        self::sabotage('off_by_one', 'BEFORE INSERT ON invoices FOR EACH ROW SET NEW.vat = NEW.vat + 1',
            'AFTER INSERT ON invoices BEGIN UPDATE invoices SET vat = vat + 1 WHERE id = NEW.id; END');
        try {
            $this->import(self::book('1-tidy'));
            $this->fail('The import should have been cancelled.');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('vat amounts stored for invoices', $e->getMessage());
        } finally {
            DB::unprepared('DROP TRIGGER off_by_one');
        }
        $this->assertSame(0, DB::table('customers')->count());
    }
}
