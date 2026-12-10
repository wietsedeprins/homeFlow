<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Explicit access for an organization to a property, given by an owner (ADR 0003).
     *
     * A grant starts as an invitation to a contact e-mail address. It becomes active only when an
     * owner or admin of an organization accepts it for that organization. Access to individual
     * people goes through property_ownerships and property_memberships, not through grants.
     */
    public function up(): void
    {
        Schema::create('property_access_grants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('property_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('grantee_organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->string('invited_email');
            $table->char('token_hash', 64)->unique();
            $table->timestamp('invitation_expires_at');
            $table->foreignUuid('granted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('scope_type', 20)->default('property');
            $table->string('permission', 20);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->foreignUuid('accepted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignUuid('revoked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['grantee_organization_id', 'revoked_at']);
            $table->index(['property_id', 'created_at']);
        });

        DB::statement("ALTER TABLE property_access_grants ADD CONSTRAINT property_access_grants_scope_check CHECK (scope_type IN ('property'))");
        DB::statement("ALTER TABLE property_access_grants ADD CONSTRAINT property_access_grants_permission_check CHECK (permission IN ('view', 'edit'))");
        // An accepted grant always names exactly one organization.
        DB::statement('ALTER TABLE property_access_grants ADD CONSTRAINT property_access_grants_grantee_check CHECK (accepted_at IS NULL OR grantee_organization_id IS NOT NULL)');
        // At most one non-revoked grant per property and organization.
        DB::statement('CREATE UNIQUE INDEX property_access_grants_current_unique ON property_access_grants (property_id, grantee_organization_id) WHERE revoked_at IS NULL AND grantee_organization_id IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('property_access_grants');
    }
};
