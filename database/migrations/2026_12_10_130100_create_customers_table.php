<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Customers of an organization (CRM-001). Always scoped to one organization.
     */
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $table->string('customer_type', 20);
            $table->string('display_name');
            $table->string('company_name')->nullable();
            $table->string('vat_number', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('street')->nullable();
            $table->string('house_number', 20)->nullable();
            $table->string('unit', 20)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('city')->nullable();
            $table->char('country_code', 2)->nullable();
            $table->string('status', 20)->default('active');
            $table->foreignUuid('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->timestamp('archived_at')->nullable();

            $table->index(['organization_id', 'status', 'display_name']);
        });

        DB::statement("ALTER TABLE customers ADD CONSTRAINT customers_type_check CHECK (customer_type IN ('private', 'business'))");
        DB::statement("ALTER TABLE customers ADD CONSTRAINT customers_status_check CHECK (status IN ('active', 'archived'))");
        DB::statement("ALTER TABLE customers ADD CONSTRAINT customers_archived_check CHECK ((status = 'archived') = (archived_at IS NOT NULL))");
        DB::statement('CREATE INDEX customers_email_lower_index ON customers (organization_id, lower(email))');
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
