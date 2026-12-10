<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Invitations for people: a co-owner (role "owner") or a member (family/resident/tenant).
     */
    public function up(): void
    {
        Schema::create('property_invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('property_id')->constrained()->restrictOnDelete();
            $table->string('email');
            $table->string('role', 20);
            // Only a SHA-256 hash of the token is stored; the plain token exists only in the e-mail.
            $table->char('token_hash', 64)->unique();
            $table->foreignUuid('invited_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->foreignUuid('accepted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['property_id', 'created_at']);
        });

        DB::statement("ALTER TABLE property_invitations ADD CONSTRAINT property_invitations_role_check CHECK (role IN ('owner', 'family', 'resident', 'tenant'))");
        DB::statement('CREATE UNIQUE INDEX property_invitations_open_unique ON property_invitations (property_id, lower(email)) WHERE accepted_at IS NULL AND revoked_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('property_invitations');
    }
};
