<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Residents, family members and tenants: people with read access to a property who are
     * not its owners.
     */
    public function up(): void
    {
        Schema::create('property_memberships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('property_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained()->restrictOnDelete();
            $table->string('role', 20);
            $table->string('status', 20)->default('active');
            $table->foreignUuid('invited_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->foreignUuid('removed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['property_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });

        DB::statement("ALTER TABLE property_memberships ADD CONSTRAINT property_memberships_role_check CHECK (role IN ('family', 'resident', 'tenant'))");
        DB::statement("ALTER TABLE property_memberships ADD CONSTRAINT property_memberships_status_check CHECK (status IN ('active', 'removed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('property_memberships');
    }
};
