<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row that every import, later answer and undo locks first, so that they run one after another.
        Schema::create('import_gate', fn (Blueprint $t) => $t->unsignedTinyInteger('id')->primary());
        DB::table('import_gate')->insert(['id' => 1]);

        Schema::create('imports', function (Blueprint $t) {
            $t->id();
            $t->string('file_name');
            $t->char('file_hash', 64)->index();
            $t->string('file_path');
            $t->string('state', 10)->default('preview'); // preview, done, undone
            $t->json('answers');
            $t->json('counts')->nullable();
            $t->json('money')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
        });
        Schema::create('import_rows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('import_id')->constrained()->cascadeOnDelete();
            $t->string('unit', 100);
            $t->string('sheet', 40);
            $t->unsignedInteger('row');
            $t->string('kind', 10);
            $t->string('status', 10);
            $t->string('record_table', 20)->nullable();
            $t->unsignedBigInteger('record_id')->nullable();
            $t->text('because')->nullable();
            // Text on purpose: MySQL sorts the keys of a JSON column, and the order of cells and choices means something.
            $t->mediumText('raw');
            $t->json('money');
            $t->mediumText('asks');
            $t->json('notes');
            $t->unique(['import_id', 'unit']);
            $t->index(['record_table', 'record_id']);
        });
        Schema::create('import_listed', function (Blueprint $t) {
            $t->id();
            $t->foreignId('import_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 60);
            $t->string('sheet', 40);
            $t->unsignedInteger('row')->nullable();
            $t->mediumText('text');
        });
        Schema::create('import_fills', function (Blueprint $t) {
            $t->id();
            $t->foreignId('import_id')->constrained()->cascadeOnDelete();
            $t->string('record_table', 20);
            $t->unsignedBigInteger('record_id');
            $t->string('field', 20);
            $t->text('value');
        });

        Schema::create('customers', function (Blueprint $t) {
            $this->record($t);
            $t->string('name', 190)->index();
            $t->string('contact', 190)->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('mobile', 20)->nullable();
            $t->string('email', 190)->nullable();
            $t->text('address')->nullable();
            $t->string('postcode', 190)->nullable();
            $t->text('notes')->nullable();
        });
        Schema::create('staff', function (Blueprint $t) {
            $this->record($t);
            $t->string('name', 190)->index();
            $t->string('role', 190)->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('mobile', 20)->nullable();
            $t->string('email', 190)->nullable();
            $t->unsignedBigInteger('rate')->nullable()->comment('pence per hour');
            $t->text('notes')->nullable();
        });
        // "jobs" is the name of Laravel's queue table.
        Schema::create('work_jobs', function (Blueprint $t) {
            $this->record($t);
            $t->string('number', 40)->unique();
            $t->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $t->foreignId('staff_id')->nullable()->constrained('staff')->restrictOnDelete();
            $t->text('title')->nullable();
            $t->text('site')->nullable();
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->string('status', 20)->nullable();
            $t->unsignedBigInteger('price')->nullable()->comment('pence');
            $t->string('price_basis', 10)->default('unstated')->comment('net, gross or unstated');
            $t->text('notes')->nullable();
        });
        foreach (['quotes', 'invoices'] as $table) {
            Schema::create($table, function (Blueprint $t) use ($table) {
                $this->record($t);
                $t->string('number', 40)->unique();
                $t->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
                $t->foreignId('job_id')->nullable()->constrained('work_jobs')->restrictOnDelete();
                if ($table === 'quotes') {
                    $t->date('quoted_on')->nullable();
                    $t->text('title')->nullable();
                } else {
                    $t->date('issued_on')->nullable();
                    $t->date('due_on')->nullable();
                    $t->date('paid_on')->nullable();
                }
                foreach (['net', 'vat', 'gross'] as $money) {
                    $t->unsignedBigInteger($money)->nullable()->comment('pence');
                }
                $t->string('status', 20)->nullable();
                $t->text('notes')->nullable();
            });
        }
        Schema::create('hours', function (Blueprint $t) {
            $this->record($t);
            $t->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            $t->foreignId('job_id')->nullable()->constrained('work_jobs')->restrictOnDelete();
            $t->date('worked_on');
            $t->unsignedInteger('seconds');
            $t->text('notes')->nullable();
        });
    }

    /** What every record has: where it came from, and a version that goes up with each edit. */
    private function record(Blueprint $t): void
    {
        $t->id();
        $t->foreignId('import_id')->nullable()->constrained()->restrictOnDelete();
        $t->string('source_sheet', 40)->nullable();
        $t->unsignedInteger('source_row')->nullable();
        $t->mediumText('extra')->nullable();
        $t->unsignedInteger('version')->default(1);
        $t->timestamps();
    }

    public function down(): void
    {
        foreach (['hours', 'invoices', 'quotes', 'work_jobs', 'staff', 'customers', 'import_fills', 'import_listed', 'import_rows', 'imports', 'import_gate'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
