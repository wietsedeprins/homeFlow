<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who owns a property, as stated by the users themselves (HomeFlow does not verify deeds).
     * Ownership is history: ending it sets valid_until instead of deleting the row.
     */
    public function up(): void
    {
        Schema::create('property_ownerships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('property_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('valid_from');
            $table->timestamp('valid_until')->nullable();
            $table->foreignUuid('ended_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'valid_until']);
        });

        // A user holds at most one current ownership per property.
        DB::statement('CREATE UNIQUE INDEX property_ownerships_current_unique ON property_ownerships (property_id, user_id) WHERE valid_until IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('property_ownerships');
    }
};
