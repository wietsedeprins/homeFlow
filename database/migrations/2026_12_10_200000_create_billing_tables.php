<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Sprint 10: plans, limits, subscriptions and payments (ADR 0014). Mollie is the source of the
 * payment status; these tables are the local projection. Plans and limits are data, not code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key')->unique();
            $table->string('name');
            $table->string('description')->nullable();
            $table->unsignedInteger('monthly_price_cents')->nullable();
            $table->unsignedInteger('yearly_price_cents')->nullable();
            $table->char('currency', 3)->default('EUR');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('plan_features', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('plan_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            // Null means no limit.
            $table->unsignedBigInteger('limit_value')->nullable();
            $table->timestamps();
            $table->unique(['plan_id', 'key']);
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignUuid('plan_id')->constrained()->restrictOnDelete();
            $table->string('status');
            $table->string('interval')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_ends_at')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('provider')->nullable();
            $table->string('provider_customer_id')->nullable();
            $table->string('provider_subscription_id')->nullable();
            $table->string('provider_mandate_id')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('subscription_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('plan_id')->constrained()->restrictOnDelete();
            $table->string('interval');
            $table->string('provider');
            $table->string('provider_payment_id')->nullable();
            $table->string('sequence_type');
            $table->unsignedInteger('amount_cents');
            $table->char('currency', 3);
            $table->string('status');
            $table->timestamp('paid_at')->nullable();
            $table->foreignUuid('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['provider', 'provider_payment_id']);
        });

        // Inbox of processed provider events: the unique key blocks double processing.
        Schema::create('billing_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('provider');
            $table->string('resource_id');
            $table->string('resource_status');
            $table->foreignUuid('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->string('result');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['provider', 'resource_id', 'resource_status']);
        });

        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_status_check CHECK (status IN ('trialing', 'active', 'past_due', 'cancelled'))");
        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_interval_check CHECK (interval IS NULL OR interval IN ('month', 'year'))");
        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_trial_check CHECK (status <> 'trialing' OR trial_ends_at IS NOT NULL)");
        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_paid_check CHECK (status = 'trialing' OR (interval IS NOT NULL AND current_period_ends_at IS NOT NULL))");
        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_grace_check CHECK (status <> 'past_due' OR grace_ends_at IS NOT NULL)");
        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_cancelled_check CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL))");
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_interval_check CHECK (interval IN ('month', 'year'))");
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_sequence_check CHECK (sequence_type IN ('first', 'recurring'))");
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (status IN ('open', 'pending', 'authorized', 'paid', 'failed', 'expired', 'canceled'))");
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_paid_check CHECK ((status = 'paid') = (paid_at IS NOT NULL))");
        DB::statement("ALTER TABLE billing_events ADD CONSTRAINT billing_events_result_check CHECK (result IN ('processed', 'ignored'))");

        $this->seedDefaultPlans();
        $this->startTrialsForExistingOrganizations();
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_events');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plan_features');
        Schema::dropIfExists('plans');
    }

    /**
     * Starting values (product decision 10/12/2026). Prices are provisional; change them in the
     * database, not in code.
     */
    private function seedDefaultPlans(): void
    {
        $plans = [
            ['key' => 'starter', 'name' => 'Starter', 'monthly' => 2900, 'yearly' => 29000, 'sort' => 1,
                'limits' => ['members' => 3, 'properties' => 100, 'storage_bytes' => 10 * 1024 ** 3]],
            ['key' => 'pro', 'name' => 'Pro', 'monthly' => 7900, 'yearly' => 79000, 'sort' => 2,
                'limits' => ['members' => 15, 'properties' => 1000, 'storage_bytes' => 100 * 1024 ** 3]],
        ];

        foreach ($plans as $plan) {
            $id = (string) Str::uuid7();
            DB::table('plans')->insert([
                'id' => $id,
                'key' => $plan['key'],
                'name' => $plan['name'],
                'monthly_price_cents' => $plan['monthly'],
                'yearly_price_cents' => $plan['yearly'],
                'currency' => 'EUR',
                'is_active' => true,
                'sort_order' => $plan['sort'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($plan['limits'] as $key => $value) {
                DB::table('plan_features')->insert([
                    'id' => (string) Str::uuid7(),
                    'plan_id' => $id,
                    'key' => $key,
                    'limit_value' => $value,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    /** Organizations that exist before billing start a fresh trial, so nobody is locked out. */
    private function startTrialsForExistingOrganizations(): void
    {
        $planId = DB::table('plans')->where('key', config()->string('homeflow.billing.trial_plan'))->value('id');
        $days = config()->integer('homeflow.billing.trial_days');

        foreach (DB::table('organizations')->pluck('id') as $organizationId) {
            DB::table('subscriptions')->insert([
                'id' => (string) Str::uuid7(),
                'organization_id' => $organizationId,
                'plan_id' => $planId,
                'status' => 'trialing',
                'trial_ends_at' => now()->addDays($days),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
};
