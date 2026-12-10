<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Private documents of a property (ADR 0004, ADR 0009). Every document belongs to exactly one
     * property and optionally to one installation of that same property: explicit foreign keys
     * instead of polymorphic links, so authorization always resolves through the property.
     */
    public function up(): void
    {
        // Lets documents reference (asset, property) together, so a document can never point to an
        // installation of another property.
        Schema::table('assets', function (Blueprint $table) {
            $table->unique(['id', 'property_id']);
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('property_id')->constrained()->restrictOnDelete();
            $table->uuid('asset_id')->nullable();
            $table->string('title');
            $table->string('document_type', 30);
            $table->date('document_date')->nullable();
            $table->string('visibility', 20)->default('all');
            $table->string('disk', 50);
            $table->string('storage_key')->unique();
            $table->string('original_filename');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->char('checksum_sha256', 64);
            $table->foreignUuid('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('uploaded_by_organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->timestamps();
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('purged_at')->nullable();
            $table->foreignUuid('purged_by_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->foreign(['asset_id', 'property_id'])->references(['id', 'property_id'])->on('assets')->restrictOnDelete();
            $table->index(['property_id', 'purged_at', 'archived_at']);
            $table->index('asset_id');
        });

        DB::statement("ALTER TABLE documents ADD CONSTRAINT documents_type_check CHECK (document_type IN ('invoice', 'quote', 'warranty', 'certificate', 'manual', 'photo', 'plan', 'contract', 'other'))");
        DB::statement("ALTER TABLE documents ADD CONSTRAINT documents_visibility_check CHECK (visibility IN ('all', 'owners'))");
        DB::statement('ALTER TABLE documents ADD CONSTRAINT documents_size_check CHECK (size_bytes > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');

        Schema::table('assets', function (Blueprint $table) {
            $table->dropUnique(['id', 'property_id']);
        });
    }
};
