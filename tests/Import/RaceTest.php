<?php

namespace Tests\Import;

use Illuminate\Support\Facades\DB;

/** Two people press the button at the same moment. Real processes, each with its own connection. */
class RaceTest extends ImportCase
{
    /**
     * @param  list<list<int|string>>  $calls
     * @return list<string>
     */
    private function atOnce(array $calls): array
    {
        $root = storage_path('framework/testing/'.DB::getDatabaseName());
        $running = [];
        foreach ($calls as $i => $call) {
            $command = [PHP_BINARY, '-d', 'memory_limit=512M', base_path('tests/Support/race.php'), $root, ...array_map(strval(...), $call)];
            $running[] = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i], base_path());
        }
        foreach ($pipes as $p) {
            $this->assertSame("ready\n", fgets($p[1]));
        }
        foreach ($pipes as $p) {
            fwrite($p[0], "go\n");
        }
        $said = [];
        foreach ($running as $i => $p) {
            $said[] = $out = stream_get_contents($pipes[$i][1]).stream_get_contents($pipes[$i][2]);
            $this->assertSame(0, proc_close($p), $out);
            $this->assertMatchesRegularExpression('~^(done|refused: .+)$~', $out);
        }

        return $said;
    }

    private static function done(array $said): int
    {
        return count(array_keys($said, 'done', true));
    }

    public function test_one_import_confirmed_five_times_at_once_is_stored_once(): void
    {
        $a = $this->service->upload(self::book('3-dates'), 'a.xlsx')['id'];
        $b = $this->service->upload(self::book('3-dates'), 'a.xlsx')['id'];
        $digest = $this->service->preview($a)->digest();

        $said = $this->atOnce([['commit', $a, $digest], ['commit', $b, $digest], ['commit', $a, $digest], ['commit', $b, $digest], ['commit', $a, $digest]]);

        $this->assertSame(1, self::done($said), implode("\n", $said));
        $this->assertSame(1, DB::table('imports')->where('state', 'done')->count());
        $this->assertSame(1, DB::table('customers')->distinct()->count('import_id'));
    }

    public function test_two_workbooks_with_the_same_records_do_not_store_them_twice(): void
    {
        $a = $this->service->upload(self::book('3-dates'), 'a.xlsx')['id'];
        $b = $this->service->upload($this->savedAgain(self::book('3-dates')), 'b.xlsx')['id'];

        $said = $this->atOnce([['commit', $a, $this->service->preview($a)->digest()], ['commit', $b, $this->service->preview($b)->digest()]]);

        $this->assertSame(1, self::done($said), implode("\n", $said));
        $this->assertStringContainsString('changed since this preview', implode('', $said));
    }

    public function test_an_edit_during_an_undo_is_either_kept_or_refused(): void
    {
        for ($round = 0; $round < 3; $round++) {
            [$id] = $this->import($this->savedAgain(self::book('3-dates')));
            $customer = DB::table('customers')->where('import_id', $id)->min('id');

            [$undo, $edit] = $said = $this->atOnce([['undo', $id], ['edit', $id, $customer]]);

            $this->assertSame(1, self::done($said), implode("\n", $said));
            $this->assertSame($undo === 'done' ? null : '01632 960999', DB::table('customers')->where('id', $customer)->value('phone'), "$undo / $edit");
            if ($undo !== 'done') {
                DB::table('customers')->where('id', $customer)->update(['version' => 1]);
                $this->service->undo($id);
            }
        }
    }
}
