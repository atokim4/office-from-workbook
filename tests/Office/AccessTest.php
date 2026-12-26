<?php

namespace Tests\Office;

use App\Import\WorkbookReader;
use App\Office\Access;
use App\Office\Export;
use App\Office\Refused;
use Illuminate\Support\Facades\DB;
use Tests\Import\ImportCase;

class AccessTest extends ImportCase
{
    protected array $exceptTables = ['migrations', 'import_gate', 'number_series'];

    /** @return array<string, list<list<string>>> sheet => rows as shown */
    private function exported(Access $access): array
    {
        $path = tempnam(sys_get_temp_dir(), 'out');
        Export::write($access, $path);
        $sheets = [];
        foreach ((new WorkbookReader)->read($path)['sheets'] as $s) {
            foreach ($s->cells as $row) {
                foreach ($row as $c) {
                    $this->assertNull($c->formula, "{$c->at} is a formula");
                }
                $sheets[$s->name][] = array_map(fn ($c) => $c->shown(), array_values($row));
            }
        }

        return $sheets;
    }

    public function test_a_worker_gets_only_their_own_jobs_and_hours_and_no_money(): void
    {
        $this->import(self::book('1-tidy'));
        $tomasz = DB::table('staff')->where('name', 'Tomasz Wilk')->value('id');
        $me = new Access('worker', $tomasz);
        $this->assertSame(DB::table('work_jobs')->where('staff_id', $tomasz)->count(), $me->see('work_jobs')->count());
        $this->assertNull($me->see('work_jobs')->where('number', '2002')->first(), 'a job of someone else');
        $this->assertObjectNotHasProperty('price', $me->see('work_jobs')->first());
        $this->assertObjectNotHasProperty('extra', $me->see('work_jobs')->first());

        $out = $this->exported($me);
        $this->assertSame(['Customers', 'Jobs', 'Hours'], array_keys($out));
        $this->assertSame(['Job No', 'Customer', 'Description', 'Site', 'Start', 'Finish', 'Status'], $out['Jobs'][0]);
        $this->assertStringNotContainsString('Priti', json_encode($out));
        foreach (['staff', 'quotes', 'invoices', 'users', 'imports'] as $table) {
            foreach ([$me, new Access('worker', null), new Access('nobody', $tomasz)] as $who) {
                try {
                    $who->see($table);
                    $this->fail("$table was shown");
                } catch (Refused) {
                    $this->addToAssertionCount(1);
                }
            }
        }
        $this->assertObjectNotHasProperty('rate', (new Access('office', null))->see('staff')->first());
    }

    public function test_an_export_comes_back_in_with_the_same_records(): void
    {
        $this->import(self::book('1-tidy'));
        DB::table('customers')->where('name', 'Kestrel Self Storage')->update(['notes' => '=HYPERLINK("http://bad.example","open")']);
        $before = self::records();
        $path = tempnam(sys_get_temp_dir(), 'out');
        Export::write(new Access('owner', null), $path);
        [, $plan] = $this->import($path);

        $this->assertSame($before, self::records());
        $this->assertSame(['rows' => 124, 'imported' => 0, 'merged' => 124, 'needs_you' => 0, 'left_out' => 0], $plan->counts());
        $this->assertStringContainsString('=HYPERLINK', json_encode($this->exported(new Access('owner', null))['Customers']));
    }
}
