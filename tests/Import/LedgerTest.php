<?php

namespace Tests\Import;

use App\Import\Known;
use App\Import\Listed;
use App\Import\Planner;
use App\Import\WorkbookReader;
use Illuminate\Support\Facades\DB;

/** The counts that stop an import when the code itself is wrong. */
class LedgerTest extends ImportCase
{
    private function plan(string $name)
    {
        return (new Planner(new Known))->plan((new WorkbookReader)->read(self::book($name)));
    }

    public function test_a_lost_cell_stops_everything(): void
    {
        $plan = $this->plan('5-layout');
        $plan->mustAddUp();
        array_shift($plan->listed);

        $this->expectExceptionMessage('accounted for');
        $plan->mustAddUp();
    }

    public function test_a_cell_counted_twice_stops_everything(): void
    {
        $plan = $this->plan('5-layout');
        $plan->listed[] = new Listed('note', 'Office', 5, 'again', ['A5']);

        $this->expectExceptionMessage('1 of them more than once');
        $plan->mustAddUp();
    }

    public function test_an_amount_that_changed_on_the_way_stops_everything(): void
    {
        $plan = $this->plan('1-tidy');
        $plan->units['Invoices!2:1']->money['net']++;

        $this->expectExceptionMessage("don't add up");
        $plan->mustAddUp();
    }

    public function test_a_row_that_was_not_stored_cancels_the_import(): void
    {
        // The database takes one hours row away again before the import has finished.
        self::sabotage('lose_one', "AFTER INSERT ON import_rows FOR EACH ROW IF NEW.unit = 'Hours!61:1' THEN DELETE FROM hours WHERE id = NEW.record_id; END IF",
            "AFTER INSERT ON import_rows WHEN NEW.unit = 'Hours!61:1' BEGIN DELETE FROM hours WHERE id = NEW.record_id; END");
        try {
            $this->import(self::book('1-tidy'));
            $this->fail('The import should have been cancelled.');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('60 hours should have been stored, 59 were', $e->getMessage());
        } finally {
            DB::unprepared('DROP TRIGGER lose_one');
        }
        $this->assertSame(0, DB::table('customers')->count());
    }

    public function test_a_filled_field_never_replaces_a_value(): void
    {
        $id = DB::table('customers')->insertGetId(['name' => 'Kestrel Self Storage', 'phone' => '01632960106']);
        $fill = new \ReflectionMethod($this->service, 'fill');
        DB::table('customers')->where('id', $id)->update(['email' => 'typed@meanwhile.example']);
        $fill->invoke($this->service, 0, 'customers', $id, ['email' => 'from@workbook.example']);

        $this->assertSame('typed@meanwhile.example', DB::table('customers')->value('email'));
    }

    public function test_firms_named_like_notes_and_totals_are_customers(): void
    {
        $names = ['Key Cutters Ltd', 'Notes & Co', 'NB Joinery', 'Total Fitness', 'Printed Things', 'Updated Interiors'];
        [$id] = $this->import($this->make(['C' => [['Customer', 'Phone'], ...array_map(fn ($n, $i) => [$n, '0163296000'.$i], $names, array_keys($names)), ['Note: ring first'], ['Updated 3 May']]]));

        $this->assertSame($names, DB::table('customers')->orderBy('id')->pluck('name')->all());
        $this->assertSame(['Note: ring first', 'Updated 3 May'], DB::table('import_listed')->where('import_id', $id)->where('kind', 'note')->pluck('text')->all());
    }

    public function test_a_sentence_under_a_table_is_a_note(): void
    {
        [$id] = $this->import($this->make(['Q' => [['Quote No', 'Customer', 'Net'], ['1', 'Aldous Ferreira', 100], [], ['All prices are without VAT']]]));

        $this->assertSame(1, DB::table('import_rows')->where('import_id', $id)->count());
        $this->assertSame('All prices are without VAT', DB::table('import_listed')->where('kind', 'note')->value('text'));
    }
}
