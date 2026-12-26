<?php

namespace Tests\Import;

use Illuminate\Support\Facades\DB;
use Tests\Support\KeyCheck;

/** The scorer itself: a wrong import must not pass. */
class KeyCheckTest extends ImportCase
{
    public function test_the_scorer_sees_each_kind_of_mistake(): void
    {
        [$id] = $this->import(self::book('2-names'));
        $key = self::key('2-names');
        $this->assertSame([], KeyCheck::run($id, $key));

        $see = function (callable $spoil, string $expected) use ($id, $key) {
            DB::beginTransaction();
            $key = $spoil($key) ?? $key;
            $this->assertStringContainsString($expected, implode("\n", KeyCheck::run($id, $key)));
            DB::rollBack();
        };
        $see(fn () => DB::table('import_rows')->where('sheet', 'Client list')->where('row', 5)->delete() ? null : null, 'Client list row 5: LOST');
        $see(fn () => DB::table('customers')->where('name', 'J Smith')->update(['phone' => '01632960000']) ? null : null, 'phone is "01632960000"');
        $see(fn () => DB::table('import_rows')->where('row', 4)->where('sheet', 'Client list')->update(['record_id' => DB::table('customers')->where('name', 'Harris')->value('id')]) ? null : null, 'merged into Client list row 16');
        $see(fn () => DB::table('import_listed')->delete() ? null : null, 'is not listed');
        $see(function ($k) {
            array_pop($k['rows']);

            return $k;
        }, "a source row the key doesn't have");
        $see(function ($k) {
            $k['rows'][0]['ends'] = 'needs_you';

            return $k;
        }, 'should be needs_you, is imported');
        $see(function ($k) {
            $k['money']['Client list|net'] = 1;

            return $k;
        }, 'should be 1');
    }
}
