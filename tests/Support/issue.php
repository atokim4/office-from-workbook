<?php

// One of several processes that issue invoices at the same moment. The first number it takes is thrown away again.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$office = new App\Office\Invoicing;
$ids = array_map(intval(...), array_slice($argv, 1));
Illuminate\Support\Facades\DB::beginTransaction();
$office->issue($ids[0]);
Illuminate\Support\Facades\DB::rollBack();
foreach ($ids as $id) {
    $office->issue($id);
}
