<?php

// One of several processes that import, undo or edit at the same moment. Usage: race.php <storage> <what> <import> [<digest> | <customer>]
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
[, $root, $what, $id] = $argv;
Illuminate\Support\Facades\Storage::set('local', Illuminate\Support\Facades\Storage::build(['driver' => 'local', 'root' => $root, 'throw' => true]));
Illuminate\Support\Facades\DB::select('select 1');
echo "ready\n";
fgets(STDIN); // everyone is let go at once
try {
    match ($what) {
        'commit' => (new App\Import\ImportService)->commit((int) $id, $argv[4]),
        'undo' => (new App\Import\ImportService)->undo((int) $id),
        'edit' => (new App\Office\Records)->edit('customers', (int) $argv[4], 1, ['phone' => '01632 960999'], null),
    };
    echo 'done';
} catch (App\Import\RefusedFile|App\Office\Refused $e) {
    echo 'refused: ', $e->getMessage();
}
