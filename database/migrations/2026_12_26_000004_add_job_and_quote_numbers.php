<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('number_series')->insert([['name' => 'job', 'prefix' => 'LJ-', 'next' => 1], ['name' => 'quote', 'prefix' => 'LQ-', 'next' => 1]]);
    }

    public function down(): void
    {
        DB::table('number_series')->whereIn('name', ['job', 'quote'])->delete();
    }
};
