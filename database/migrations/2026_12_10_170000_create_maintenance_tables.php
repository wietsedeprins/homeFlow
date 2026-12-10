<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Maintenance plans and tasks (ADR 0011). A plan belongs to a property and optionally to one of
     * its installations; the frequency is always chosen by the user (no legal frequencies).
     * A partial unique index keeps the scheduler idempotent: at most one open task per plan.
     */
    public function up(): void
    {
        Schema::create('maintenance_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('property_id')->constrained()->restrictOnDelete();
            $table->uuid('asset_id')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('interval_value')->nullable();
            $table->string('interval_unit', 10)->nullable();
            $table->date('next_due_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignUuid('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_by_organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->timestamps();
            $table->timestamp('stopped_at')->nullable();

            $table->foreign(['asset_id', 'property_id'])->references(['id', 'property_id'])->on('assets')->restrictOnDelete();
            $table->unique(['id', 'property_id']);
            $table->index(['property_id', 'is_active']);
            $table->index('asset_id');
        });

        // Both null = once; otherwise every N months or years (1-120).
        DB::statement("ALTER TABLE maintenance_plans ADD CONSTRAINT maintenance_plans_interval_check CHECK (
            (interval_value IS NULL AND interval_unit IS NULL)
            OR (interval_unit IN ('month', 'year') AND interval_value BETWEEN 1 AND 120))");
        DB::statement('ALTER TABLE maintenance_plans ADD CONSTRAINT maintenance_plans_active_check CHECK (is_active OR next_due_on IS NULL)');

        Schema::create('maintenance_tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('maintenance_plan_id');
            $table->uuid('property_id');
            $table->date('due_on');
            $table->string('status', 20)->default('planned');
            $table->date('completed_on')->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('completed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('completed_by_organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignUuid('cancelled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->timestamp('overdue_reminder_sent_at')->nullable();
            $table->timestamps();

            $table->foreign(['maintenance_plan_id', 'property_id'])->references(['id', 'property_id'])->on('maintenance_plans')->restrictOnDelete();
            $table->unique(['id', 'property_id']);
            $table->index(['property_id', 'status', 'due_on']);
        });

        DB::statement("ALTER TABLE maintenance_tasks ADD CONSTRAINT maintenance_tasks_status_check CHECK (status IN ('planned', 'completed', 'cancelled'))");
        DB::statement("ALTER TABLE maintenance_tasks ADD CONSTRAINT maintenance_tasks_completed_check CHECK ((status = 'completed') = (completed_on IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX maintenance_tasks_one_open ON maintenance_tasks (maintenance_plan_id) WHERE status = 'planned'");

        // Documents of a completed task (invoice, certificate, photo).
        Schema::table('documents', function (Blueprint $table) {
            $table->uuid('maintenance_task_id')->nullable()->after('asset_id');
            $table->foreign(['maintenance_task_id', 'property_id'])->references(['id', 'property_id'])->on('maintenance_tasks')->restrictOnDelete();
            $table->index('maintenance_task_id');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropForeign(['maintenance_task_id', 'property_id']);
            $table->dropIndex(['maintenance_task_id']);
            $table->dropColumn('maintenance_task_id');
        });
        Schema::dropIfExists('maintenance_tasks');
        Schema::dropIfExists('maintenance_plans');
    }
};
