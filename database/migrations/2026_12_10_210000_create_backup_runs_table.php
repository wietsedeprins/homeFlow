<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 11: a record of every backup and restore check (ADR 0015). Monitoring reads the last
 * successful backup from here. Holds file names and counts only, never data or keys.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type', 20);
            $table->string('status', 20);
            $table->string('file')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->jsonb('details')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();

            $table->index(['type', 'status', 'finished_at']);
        });

        DB::statement("alter table backup_runs add constraint backup_runs_type_check check (type in ('backup', 'restore_check'))");
        DB::statement("alter table backup_runs add constraint backup_runs_status_check check (status in ('running', 'succeeded', 'failed'))");
        DB::statement("alter table backup_runs add constraint backup_runs_finished_check check ((status = 'running') = (finished_at is null))");
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_runs');
    }
};
