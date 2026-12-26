<?php

namespace Tests\Import;

use App\Import\PackageCheck;
use App\Import\RefusedFile;
use App\Import\Unit;
use Illuminate\Support\Facades\DB;

/** Undo limits, answers, changed previews and refused files. */
class RulesTest extends ImportCase
{
    private const array TWO = ['Customers' => [['Customer', 'Phone'], ['Kestrel Self Storage', '01632 960106']], 'Jobs' => [['Job No', 'Customer', 'Status'], ['1', 'Kestrel Self Storage', 'Booked']]];

    private function refusal(\Closure $do): string
    {
        try {
            $do();
        } catch (RefusedFile $e) {
            return $e->getMessage();
        }
        $this->fail('This should have been refused.');
    }

    public function test_undo_is_refused_after_an_edit(): void
    {
        [$id] = $this->import($this->make(self::TWO));
        DB::table('customers')->update(['phone' => '01632960107', 'version' => 2]);
        $before = self::records();

        $this->assertStringContainsString('customer Kestrel Self Storage was edited', $this->refusal(fn () => $this->service->undo($id)));
        $this->assertSame($before, self::records());
    }

    public function test_undo_is_refused_when_something_newer_belongs_to_it(): void
    {
        [$id] = $this->import($this->make(self::TWO));
        DB::table('invoices')->insert(['number' => 'N1', 'customer_id' => DB::table('customers')->value('id')]);

        $this->assertStringContainsString('invoice N1 belongs to one of its customers', $this->refusal(fn () => $this->service->undo($id)));
    }

    public function test_undo_is_refused_when_a_later_import_merged_into_it(): void
    {
        [$first] = $this->import($this->make(self::TWO));
        [$second] = $this->import($this->make(['Again' => self::TWO['Customers']]));

        $this->assertStringContainsString('were merged into its customers', $this->refusal(fn () => $this->service->undo($first)));
        $this->service->undo($second);
        $this->service->undo($first);
        $this->assertSame(0, DB::table('customers')->count());
    }

    public function test_undo_empties_only_the_fields_it_filled(): void
    {
        $this->import($this->make(self::TWO));
        $before = self::records();
        [$id] = $this->import($this->make(['More' => [['Customer', 'Phone', 'Email'], ['Kestrel Self Storage', '01632 960106', 'una@kestrel.example']]]));
        $this->assertSame('una@kestrel.example', DB::table('customers')->value('email'));

        $this->service->undo($id);
        $this->assertSame($before, self::records());
    }

    public function test_a_preview_that_is_no_longer_true_is_not_imported(): void
    {
        $id = $this->service->upload($this->make(self::TWO), 'x.xlsx')['id'];
        $digest = $this->service->preview($id)->digest();
        DB::table('customers')->insert(['name' => 'Kestrel Self-Storage', 'phone' => '01632960190']);

        $this->assertStringContainsString('has changed since this preview', $this->refusal(fn () => $this->service->commit($id, $digest)));
        $this->assertSame(1, DB::table('customers')->count());
    }

    public function test_an_answer_adds_the_waiting_rows_and_leaves_the_others_alone(): void
    {
        [$id, $plan] = $this->import(self::book('3-dates'));
        $asked = array_filter($plan->units, fn (Unit $u) => $u->status() === Unit::NEEDS_YOU);
        $swapped = array_values(array_filter($asked, fn (Unit $u) => str_starts_with($u->asks[0]['key'], 'swapped|')));
        $this->assertCount(4, $swapped);
        $before = self::records();

        $after = $this->service->answer($id, [$swapped[0]->asks[0]['key'] => 'swap']);

        $this->assertSame($plan->counts()['needs_you'] - 4, $after->counts()['needs_you']);
        $this->assertSame('2026-04-03', DB::table('work_jobs')->where('number', '2')->value('starts_on'));
        $now = self::records();
        $this->assertSame($before['work_jobs'], array_values(array_filter($now['work_jobs'], fn ($r) => in_array($r, $before['work_jobs'], true))));
        $this->assertSame(count($before['work_jobs']) + 4, count($now['work_jobs']));
        $this->service->undo($id);
        $this->assertSame(0, DB::table('work_jobs')->count() + DB::table('customers')->count());
    }

    public function test_answers_about_a_name_a_cell_a_row_and_a_column(): void
    {
        [$id] = $this->import(self::book('6-repeats'));
        $this->service->answer($id, ["cell|Contacts!B4" => '07700 900108', 'status|jobs|awaiting parts' => 'booked', 'row|Hours!3:1' => 'import',
            'staff member|g pugh' => 'new', 'row|Jobs!6:1' => 'skip', 'cell|Hours!D4' => '0042']);
        $this->assertSame(1, DB::table('customers')->where('name', 'Aldous Ferreira')->where('phone', '07700900108')->count());
        $this->assertSame('booked', DB::table('work_jobs')->where('number', '46')->value('status'));
        $this->assertSame('booked', DB::table('work_jobs')->where('number', '44')->value('status'));
        $this->assertSame(2, DB::table('hours')->where('seconds', 14400)->whereNotNull('job_id')->whereDate('worked_on', '2026-06-22')->where('job_id', DB::table('work_jobs')->where('number', '43')->value('id'))->count());
        $this->assertSame(2, DB::table('staff')->count());
        $this->assertSame('left_out', DB::table('import_rows')->where('unit', 'Jobs!6:1')->value('status'));

        [$sales] = $this->import(self::book('4-money'));
        $key = json_decode(DB::table('import_rows')->where('import_id', $sales)->where('sheet', 'Bills')->value('asks'), true)[0]['key'];
        $this->service->answer($sales, [$key => 'gross']);
        $this->assertSame(5000, DB::table('invoices')->where('number', 'B-1')->value('gross'));
        $this->assertNull(DB::table('invoices')->where('number', 'B-1')->value('net'));
    }

    public function test_a_number_already_in_the_app_with_other_values_asks(): void
    {
        $this->import($this->make(self::TWO));
        $other = self::TWO;
        $other['Jobs'][1][2] = 'Done';
        [$id] = $this->import($this->make($other));

        $row = DB::table('import_rows')->where('import_id', $id)->where('kind', 'jobs')->first();
        $this->assertSame('needs_you', $row->status);
        $this->assertStringContainsString('already in the app with other values', $row->asks);
        $this->assertSame('booked', DB::table('work_jobs')->value('status'));
    }

    public function test_a_printed_total_that_is_wrong_is_listed(): void
    {
        $this->import($this->make(['Q' => [['Quote No', 'Customer', 'Net'], ['1', 'Aldous Ferreira', 100], ['2', 'Aldous Ferreira', 50], ['Total', null, 170]]]));

        $this->assertStringContainsString('the rows above add up to £150.00', DB::table('import_listed')->where('kind', 'total does not match')->value('text'));
    }

    private function package(array $change): string
    {
        $path = $this->savedAgain(self::book('1-tidy'));
        $zip = new \ZipArchive;
        $zip->open($path);
        foreach ($change as $name => $body) {
            $zip->addFromString($name, $body);
        }
        $zip->close();

        return $path;
    }

    public function test_refused_files(): void
    {
        $upload = fn (string $path) => $this->refusal(fn () => $this->service->upload($path, 'x.xlsx'));
        $this->assertStringContainsString('macros', $upload($this->package(['xl/vbaProject.bin' => 'x'])));
        $this->assertStringContainsString('document type', $upload($this->package(['xl/extra.xml' => '<?xml version="1.0"?><!DOCTYPE a [<!ENTITY b SYSTEM "file:///etc/passwd">]><a>&b;</a>'])));
        $this->assertStringContainsString('document type', $upload($this->package(['xl/extra.xml' => mb_convert_encoding('<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE a><a/>', 'UTF-16')])));
        $this->assertStringContainsString('100 MB', $upload($this->package(['xl/big.xml' => str_repeat('0', 101 * 1024 * 1024)])));
        $this->assertStringContainsString('too many parts', $upload($this->package(array_fill_keys(array_map(fn ($i) => "x/$i", range(1, 2000)), ''))));
        // A few kilobytes that would take gigabytes to open, also when the part does not look like a sheet.
        $this->assertStringContainsString('too many empty cells', $upload($this->package(['xl/any.bin' => str_repeat('<c/>', PackageCheck::MAX_MARKUP + 1)])));
        $this->assertStringContainsString('200,000 filled', $upload($this->package(['xl/any.bin' => str_repeat('<c><v>1</v></c>', 200_100)])));
        $text = tempnam(sys_get_temp_dir(), 'book');
        file_put_contents($text, 'Customer,Phone');
        $this->assertStringContainsString('not an .xlsx', $upload($text));
        file_put_contents($text, str_repeat('0', 10 * 1024 * 1024 + 1));
        $this->assertStringContainsString('larger than 10 MB', $upload($text));
        $this->assertSame(0, DB::table('imports')->count());
    }
}
