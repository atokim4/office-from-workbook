<?php

namespace Tests\Import;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use Tests\Support\GateCheck;

/** The scorer of the sealed gate has to be right before it sees a sealed workbook: a good import passes, each fault counts once. */
class GateCheckTest extends ImportCase
{
    /** The practice keys, with every row that must simply go in marked as clean. */
    private static function gateKey(string $name): array
    {
        $key = self::key($name);
        foreach ($key['rows'] as &$r) {
            $r['clean'] = $r['ends'] === 'imported';
            $r['table'] = $r['values']['table'] ?? null;
            unset($r['values']['table'], $r['values']['extra']);
        }

        return $key;
    }

    #[DataProviderExternal(PracticeTest::class, 'books')]
    public function test_a_good_import_passes(string $name): void
    {
        [$id] = $this->import(self::book($name));
        $s = GateCheck::run($id, self::gateKey($name));

        $this->assertSame([[], [], [], [], []], [$s['lost'], $s['wrong'], $s['wrongMerges'], $s['asked'], $s['other']]);
        $this->assertSame($s['clean'], $s['cleanImported']);
        $this->assertGreaterThan(0, $s['clean']);
    }

    public function test_each_fault_is_counted_where_it_belongs(): void
    {
        [$id] = $this->import(self::book('2-names'));
        $see = function (string $in, callable $spoil, int $times = 1) use ($id) {
            $key = self::gateKey('2-names');
            DB::beginTransaction();
            $spoil($key);
            $s = GateCheck::run($id, $key);
            DB::rollBack();
            $this->assertCount($times, $s[$in], $in.': '.json_encode($s));
        };
        $row = fn (string $sheet, int $n) => DB::table('import_rows')->where('sheet', $sheet)->where('row', $n);
        $see('lost', fn () => $row('Client list', 5)->delete());
        $see('wrongMerges', fn () => $row('Client list', 4)->update(['record_id' => DB::table('customers')->where('name', 'Harris')->value('id')]));
        $see('wrongMerges', function (&$key) {
            $key['rows'][1] = ['ends' => 'imported', 'values' => []] + $key['rows'][1];
        });
        $see('wrong', function (&$key) {
            $key['rows'][3]['ends'] = 'needs_you'; // the app was sure where it should have asked
        });
        $see('wrong', fn () => DB::table('work_jobs')->where('number', 'J100')->update(['customer_id' => DB::table('customers')->where('name', 'Harris')->value('id')]));
        $see('wrong', function (&$key) {
            unset($key['rows'][3]);
        });
        $see('asked', fn () => $row('Client list', 5)->update(['status' => 'needs_you']));
        $see('other', fn () => DB::table('customers')->where('name', 'J Smith')->update(['phone' => '01632960000']));

        // Nothing imported at all is no pass either.
        DB::table('import_rows')->update(['status' => 'needs_you']);
        $this->assertSame(0, GateCheck::run($id, self::gateKey('2-names'))['cleanImported']);
    }

    public function test_a_comment_shown_nowhere_is_lost(): void
    {
        [$id] = $this->import(self::book('5-layout'));
        DB::table('import_listed')->where('kind', 'comment')->delete();

        $this->assertSame(['Clients: "Always ask for Orla" is shown nowhere'], preg_replace('~^[^:]+~', 'Clients', GateCheck::run($id, self::gateKey('5-layout'))['lost']));
    }

    public function test_a_wrong_penny_or_day_counts(): void
    {
        [$id] = $this->import(self::book('1-tidy'));
        DB::table('invoices')->where('number', 'INV-501')->update(['vat' => DB::raw('vat + 1')]);
        DB::table('hours')->orderBy('id')->limit(1)->update(['worked_on' => '2026-02-03']);

        $this->assertCount(2, GateCheck::run($id, self::gateKey('1-tidy'))['wrong']);
    }
}
