<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Work orders (ADR 0012). A work order belongs to one organization and one property (and
     * optionally one installation of that property). It never gives property access by itself:
     * the organization still needs an active grant (CLAUDE.md, rule 10).
     */
    public function up(): void
    {
        Schema::create('work_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->foreignUuid('property_id')->constrained()->restrictOnDelete();
            $table->uuid('asset_id')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status', 20)->default('new');
            $table->string('priority', 10)->default('normal');
            $table->date('scheduled_on')->nullable();
            $table->foreignUuid('assigned_to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignUuid('completed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('report')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->foreign(['asset_id', 'property_id'])->references(['id', 'property_id'])->on('assets')->restrictOnDelete();
            $table->unique(['organization_id', 'number']);
            $table->unique(['id', 'property_id']);
            $table->index(['organization_id', 'status']);
            $table->index(['assigned_to_user_id', 'status']);
            $table->index(['property_id', 'status']);
            $table->index('asset_id');
        });

        DB::statement("ALTER TABLE work_orders ADD CONSTRAINT work_orders_status_check CHECK (status IN ('new', 'scheduled', 'in_progress', 'completed', 'cancelled'))");
        DB::statement("ALTER TABLE work_orders ADD CONSTRAINT work_orders_priority_check CHECK (priority IN ('low', 'normal', 'high', 'urgent'))");
        DB::statement("ALTER TABLE work_orders ADD CONSTRAINT work_orders_completed_check CHECK ((status = 'completed') = (completed_at IS NOT NULL))");
        DB::statement("ALTER TABLE work_orders ADD CONSTRAINT work_orders_cancelled_check CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL))");
        DB::statement("ALTER TABLE work_orders ADD CONSTRAINT work_orders_scheduled_check CHECK (status <> 'scheduled' OR scheduled_on IS NOT NULL)");
        DB::statement('ALTER TABLE work_orders ADD CONSTRAINT work_orders_number_check CHECK (number > 0)');

        // Append-only history: creation, changes, (re)assignments, status changes and internal notes.
        Schema::create('work_order_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('work_order_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 20);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->foreignUuid('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body')->nullable();
            $table->json('changes')->nullable();
            $table->timestamp('created_at');

            $table->index(['work_order_id', 'created_at']);
        });

        DB::statement("ALTER TABLE work_order_logs ADD CONSTRAINT work_order_logs_type_check CHECK (type IN ('created', 'updated', 'assigned', 'unassigned', 'status', 'note', 'document'))");

        // Photos and documents added to a work order.
        Schema::table('documents', function (Blueprint $table) {
            $table->uuid('work_order_id')->nullable()->after('maintenance_task_id');
            $table->foreign(['work_order_id', 'property_id'])->references(['id', 'property_id'])->on('work_orders')->restrictOnDelete();
            $table->index('work_order_id');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropForeign(['work_order_id', 'property_id']);
            $table->dropIndex(['work_order_id']);
            $table->dropColumn('work_order_id');
        });

        Schema::dropIfExists('work_order_logs');
        Schema::dropIfExists('work_orders');
    }
};
