<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Demo requests from the public marketing site (ADR 0018). Personal data of prospects: kept only
 * for the configured retention period, then deleted by `model:prune`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 100);
            $table->string('email', 255);
            $table->string('company', 150);
            $table->string('phone', 40)->nullable();
            $table->string('sector', 30);
            $table->text('message')->nullable();
            $table->timestampsTz();
            $table->index('created_at');
        });

        DB::statement("alter table demo_requests add constraint demo_requests_sector_check check (sector in ('heating', 'solar', 'ventilation', 'electrical', 'charging', 'renovation', 'other'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_requests');
    }
};
