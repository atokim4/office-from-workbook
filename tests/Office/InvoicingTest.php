<?php

namespace Tests\Office;

use App\Office\Invoicing;
use App\Office\Records;
use App\Office\Refused;
use App\Office\Totals;
use Illuminate\Support\Facades\DB;
use Tests\Import\ImportCase;

class InvoicingTest extends ImportCase
{
    protected array $exceptTables = ['migrations', 'import_gate', 'number_series'];

    private Invoicing $office;

    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('number_series')->update(['next' => 1]);
        $this->office = new Invoicing;
        $this->customer = DB::table('customers')->insertGetId(['name' => 'Kestrel Self Storage']);
    }

    private function draft(int $price = 1003): int
    {
        return $this->office->draft($this->customer, null, [['description' => 'Lights', 'quantity' => 1000, 'unit_price' => $price, 'vat_rate' => 2000]]);
    }

    public function test_totals_are_whole_pence_with_vat_per_rate(): void
    {
        $this->assertSame(38, Totals::line(1500, 25)); // 37.5p
        // three lines of 0.12 net: line by line VAT would be 3 x 2p = 6p, on the sum it is 7.2p = 7p
        $this->assertSame(['net' => 36, 'vat' => 7, 'gross' => 43], Totals::of(array_fill(0, 3, ['net' => 12, 'vat_rate' => 2000])));
        $this->assertSame(['net' => 1150, 'vat' => 208, 'gross' => 1358], Totals::of([['net' => 1000, 'vat_rate' => 2000], ['net' => 150, 'vat_rate' => 500]]));
    }

    public function test_numbers_have_no_gaps_or_repeats_when_many_people_issue_at_once(): void
    {
        $drafts = array_map(fn () => $this->draft(), range(1, 40));
        // Every tenth draft is asked for twice; one request rolls back after it had taken a number.
        $work = array_chunk([...$drafts, ...array_filter($drafts, fn ($i) => $i % 10 === 0, ARRAY_FILTER_USE_KEY)], 6);
        $running = [];
        foreach ($work as $ids) {
            $running[] = proc_open([PHP_BINARY, base_path('tests/Support/issue.php'), ...array_map(strval(...), $ids)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[], base_path());
        }
        foreach ($running as $i => $p) {
            $error = stream_get_contents($pipes[$i][1]).stream_get_contents($pipes[$i][2]);
            $this->assertSame(0, proc_close($p), $error);
        }
        $numbers = DB::table('invoices')->whereNotNull('number')->orderBy('number')->pluck('number')->all();
        $this->assertSame(array_map(fn ($n) => sprintf('LE-%04d', $n), range(1, 40)), $numbers);
    }

    public function test_an_issued_invoice_is_locked_but_can_be_paid(): void
    {
        $id = $this->draft();
        $this->office->issue($id);
        $version = DB::table('invoices')->where('id', $id)->value('version');
        Records::edit('invoices', $id, $version, ['status' => 'paid', 'paid_on' => '2026-12-26'], null);
        $this->assertSame('["status","paid_on"]', json_encode(array_keys(json_decode(DB::table('history')->where('action', 'edited')->value('after'), true))));

        $this->expectException(Refused::class);
        $this->expectExceptionMessage('Make a credit note instead');
        Records::edit('invoices', $id, $version + 1, ['net' => 1], null);
    }

    public function test_an_edit_from_an_old_screen_is_refused(): void
    {
        Records::edit('customers', $this->customer, 1, ['phone' => '01632960106'], null);

        $this->expectExceptionMessage('Someone else changed this record');
        Records::edit('customers', $this->customer, 1, ['phone' => '01632960107'], null);
    }

    public function test_an_invoice_is_credited_once(): void
    {
        $id = $this->draft();
        $this->office->issue($id);

        $this->assertSame('LC-0001', $this->office->credit($id));
        $this->assertSame('LC-0001', $this->office->credit($id));
        $note = DB::table('invoices')->where('credits_id', $id)->first();
        $this->assertSame([1003, 201, 1204], [$note->net, $note->vat, $note->gross]);
        $this->assertSame(1, DB::table('invoice_lines')->where('invoice_id', $note->id)->count());
    }
}
