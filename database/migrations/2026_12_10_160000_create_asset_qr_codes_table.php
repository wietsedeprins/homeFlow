<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * QR codes for installations (ADR 0010). The token itself is never stored in plain text:
     * lookup goes through its SHA-256 hash; an encrypted copy (APP_KEY) lets authorized users
     * print the same sticker again.
     */
    public function up(): void
    {
        Schema::create('asset_qr_codes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('asset_id');
            $table->uuid('property_id');
            $table->char('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->unsignedInteger('scan_count')->default(0);
            $table->timestamp('last_scanned_at')->nullable();
            $table->foreignUuid('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_by_organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->timestamps();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignUuid('revoked_by_user_id')->nullable()->constrained('users')->nullOnDelete();

            // Same property as the installation, enforced by the database.
            $table->foreign(['asset_id', 'property_id'])->references(['id', 'property_id'])->on('assets')->restrictOnDelete();
            $table->index('asset_id');
        });

        // At most one active QR code per installation.
        DB::statement('CREATE UNIQUE INDEX asset_qr_codes_one_active ON asset_qr_codes (asset_id) WHERE revoked_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_qr_codes');
    }
};
