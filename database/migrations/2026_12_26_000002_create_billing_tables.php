<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->string('number', 40)->nullable()->change(); // a draft has no number yet
            $t->string('type', 10)->default('invoice');     // invoice or credit
            $t->foreignId('credits_id')->nullable()->constrained('invoices')->restrictOnDelete();
            $t->timestamp('locked_at')->nullable();
        });
        Schema::create('invoice_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->string('description', 500);
            $t->unsignedInteger('quantity')->comment('thousandths');
            $t->unsignedBigInteger('unit_price')->comment('pence');
            $t->unsignedInteger('vat_rate')->comment('hundredths of a percent');
            $t->unsignedBigInteger('net')->comment('pence');
        });
        Schema::create('number_series', function (Blueprint $t) {
            $t->string('name', 20)->primary();
            $t->string('prefix', 10);
            $t->unsignedInteger('next')->default(1);
        });
        DB::table('number_series')->insert([['name' => 'invoice', 'prefix' => 'LE-', 'next' => 1], ['name' => 'credit', 'prefix' => 'LC-', 'next' => 1]]);
        Schema::create('history', function (Blueprint $t) {
            $t->id();
            $t->string('record_table', 20);
            $t->unsignedBigInteger('record_id');
            $t->string('action', 20);
            $t->json('before')->nullable();
            $t->json('after')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamp('at')->useCurrent();
            $t->index(['record_table', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('history');
        Schema::dropIfExists('number_series');
        Schema::dropIfExists('invoice_lines');
        Schema::table('invoices', function (Blueprint $t) {
            $t->dropConstrainedForeignId('credits_id');
            $t->dropColumn(['type', 'locked_at']);
        });
    }
};
