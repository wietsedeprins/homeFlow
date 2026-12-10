<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sprint 3: property type and basic characteristics (PROP-002).
     */
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->string('property_type', 20)->default('house')->after('name');
            $table->unsignedSmallInteger('construction_year')->nullable()->after('country_code');
            $table->unsignedInteger('living_area_m2')->nullable()->after('construction_year');
        });

        DB::statement("ALTER TABLE properties ADD CONSTRAINT properties_type_check CHECK (property_type IN ('house', 'apartment', 'other'))");
        DB::statement('ALTER TABLE properties ADD CONSTRAINT properties_area_check CHECK (living_area_m2 IS NULL OR living_area_m2 > 0)');
        DB::statement("ALTER TABLE properties ADD CONSTRAINT properties_archived_check CHECK ((status = 'archived') = (archived_at IS NOT NULL))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE properties DROP CONSTRAINT IF EXISTS properties_archived_check');
        DB::statement('ALTER TABLE properties DROP CONSTRAINT IF EXISTS properties_area_check');
        DB::statement('ALTER TABLE properties DROP CONSTRAINT IF EXISTS properties_type_check');

        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn(['property_type', 'construction_year', 'living_area_m2']);
        });
    }
};
