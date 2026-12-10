<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 9: the invited person can decline an invitation from the Home dashboard. A declined
 * invitation is also closed (revoked_at), so the open-invitation index and checks stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_invitations', function (Blueprint $table) {
            $table->timestamp('declined_at')->nullable()->after('revoked_at');
        });

        DB::statement('ALTER TABLE property_invitations ADD CONSTRAINT property_invitations_declined_check CHECK (declined_at IS NULL OR (revoked_at IS NOT NULL AND accepted_at IS NULL))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE property_invitations DROP CONSTRAINT IF EXISTS property_invitations_declined_check');

        Schema::table('property_invitations', function (Blueprint $table) {
            $table->dropColumn('declined_at');
        });
    }
};
