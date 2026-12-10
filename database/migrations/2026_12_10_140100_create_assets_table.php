<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Installations of a property (ADR 0008). Access always follows the property
     * (App\Domain\Access\PropertyAccess); created_by_organization_id is history, never access.
     */
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('property_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('asset_category_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('brand', 100)->nullable();
            $table->string('model', 100)->nullable();
            $table->string('serial_number', 100)->nullable();
            $table->date('installation_date')->nullable();
            $table->date('warranty_until')->nullable();
            $table->string('status', 20)->default('in_use');
            $table->jsonb('field_values')->default('{}');
            $table->foreignUuid('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_by_organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->timestamps();
            $table->timestamp('archived_at')->nullable();

            $table->index(['property_id', 'archived_at']);
        });

        DB::statement("ALTER TABLE assets ADD CONSTRAINT assets_status_check CHECK (status IN ('in_use', 'out_of_service'))");
        DB::statement('ALTER TABLE assets ADD CONSTRAINT assets_warranty_check CHECK (warranty_until IS NULL OR installation_date IS NULL OR warranty_until >= installation_date)');
        DB::statement("ALTER TABLE assets ADD CONSTRAINT assets_field_values_check CHECK (jsonb_typeof(field_values) = 'object')");
    }

    public function down(): void
    {
        Schema::dropIfExists('assets');
    }
};
