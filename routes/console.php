<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/** The database every visitor of the public demo gets a copy of. */
Artisan::command('demo:prepare', function () {
    $folder = config('demo.folder');
    File::deleteDirectory("$folder/template-files");
    File::ensureDirectoryExists("$folder/template-files");
    File::delete(File::glob("$folder/new.sqlite*"));
    File::put("$folder/new.sqlite", '');
    config(['database.default' => 'sqlite', 'database.connections.sqlite.url' => null, 'database.connections.sqlite.database' => "$folder/new.sqlite", 'filesystems.disks.local.root' => "$folder/template-files", 'cache.default' => 'array']);
    Illuminate\Support\Carbon::setTestNow(config('demo.today').' 08:00');
    $this->callSilently('migrate', ['--force' => true]);
    $this->callSilently('db:seed', ['--force' => true]);
    DB::statement('PRAGMA journal_mode = DELETE');
    DB::disconnect();
    File::move("$folder/new.sqlite", "$folder/template.sqlite");
    $this->info('Ready: '.round(filesize("$folder/template.sqlite") / 1024).' KB, '.config('demo.today'));
})->purpose('Make the starting copy for the public demo');
