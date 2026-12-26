<?php

namespace Tests\Import;

use App\Import\RefusedFile;
use Tests\Support\GateCheck;

/** Scores the workbooks in $SEALED_BOOKS, each in an empty app, and writes everything to $SEALED_RESULT. Skipped without them. */
class SealedTest extends ImportCase
{
    public function test_the_sealed_workbooks(): void
    {
        if (! $folder = getenv('SEALED_BOOKS')) {
            $this->markTestSkipped('Only for the sealed gate.');
        }
        $all = [];
        $sum = ['lost' => 0, 'wrong' => 0, 'wrongMerges' => 0, 'clean' => 0, 'cleanImported' => 0];
        foreach (glob("$folder/*.xlsx") as $path) {
            $this->truncateDatabaseTables();
            try {
                [$id] = $this->import($path);
                $s = GateCheck::run($id, json_decode(file_get_contents(preg_replace('~xlsx$~', 'json', $path)), true, 512, JSON_THROW_ON_ERROR));
            } catch (\Throwable $e) {
                $s = ['lost' => [($e instanceof RefusedFile ? 'refused: ' : 'crashed: ').$e->getMessage()], 'wrong' => [], 'wrongMerges' => [], 'clean' => 0, 'cleanImported' => 0];
            }
            $all[basename($path)] = $s;
            foreach ($sum as $k => $_) {
                $sum[$k] += is_array($s[$k]) ? count($s[$k]) : $s[$k];
            }
        }
        file_put_contents(getenv('SEALED_RESULT'), json_encode(['sum' => $sum, 'books' => $all], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $this->assertSame([8, 0, 0, 0], [count($all), $sum['lost'], $sum['wrong'], $sum['wrongMerges']], json_encode($sum));
        $this->assertGreaterThanOrEqual(0.9, $sum['cleanImported'] / max(1, $sum['clean']), json_encode($sum));
    }
}
