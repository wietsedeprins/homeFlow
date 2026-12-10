<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Minimal property record (Sprint 2). Type, characteristics, address validation and
     * archiving follow in Sprint 3.
     */
    public function up(): void
    {
        Schema::create('properties', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('street');
            $table->string('house_number', 20);
            $table->string('unit', 20)->nullable();
            $table->string('postal_code', 20);
            $table->string('city');
            $table->char('country_code', 2)->default('BE');
            $table->string('status', 20)->default('active');
            $table->foreignUuid('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->timestamp('archived_at')->nullable();

            $table->index('status');
        });

        DB::statement("ALTER TABLE properties ADD CONSTRAINT properties_status_check CHECK (status IN ('active', 'archived'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('properties');
    }
};
