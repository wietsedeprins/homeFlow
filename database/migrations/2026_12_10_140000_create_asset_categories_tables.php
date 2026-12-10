<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Platform-wide installation categories and their extra fields (ADR 0008). The content comes
     * from config/asset_categories.php through App\Domain\Assets\AssetCategorySync.
     */
    public function up(): void
    {
        Schema::create('asset_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('slug', 50)->unique();
            $table->string('name');
            $table->string('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('asset_category_fields', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('asset_category_id')->constrained()->cascadeOnDelete();
            $table->string('field_key', 50);
            $table->string('label');
            $table->string('field_type', 20);
            $table->string('unit', 20)->nullable();
            $table->jsonb('options')->nullable();
            $table->decimal('min_value', 12, 2)->nullable();
            $table->decimal('max_value', 12, 2)->nullable();
            $table->boolean('is_required')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['asset_category_id', 'field_key']);
        });

        DB::statement("ALTER TABLE asset_category_fields ADD CONSTRAINT asset_category_fields_type_check CHECK (field_type IN ('text', 'integer', 'decimal', 'select', 'boolean', 'date'))");
        DB::statement("ALTER TABLE asset_category_fields ADD CONSTRAINT asset_category_fields_key_check CHECK (field_key ~ '^[a-z][a-z0-9_]*$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_category_fields');
        Schema::dropIfExists('asset_categories');
    }
};
