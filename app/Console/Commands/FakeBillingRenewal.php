<?php

namespace App\Console\Commands;

use App\Domain\Billing\Actions\ProcessPayment;
use App\Domain\Billing\Gateways\FakeGateway;
use App\Models\Organization;
use App\Models\Subscription;
use Illuminate\Console\Command;

/** Development only: simulate the provider charging the next period (driver "fake"). */
class FakeBillingRenewal extends Command
{
    protected $signature = 'billing:fake-renewal {organization : De slug van de organisatie} {--failed : De betaling mislukt}';

    protected $description = 'Simuleer een verlenging van het abonnement (alleen met HOMEFLOW_BILLING_DRIVER=fake)';

    public function handle(FakeGateway $gateway, ProcessPayment $process): int
    {
        if (config('homeflow.billing.driver') !== 'fake' || app()->isProduction()) {
            $this->error('Alleen beschikbaar met HOMEFLOW_BILLING_DRIVER=fake, buiten productie.');

            return self::FAILURE;
        }

        $organization = Organization::query()->where('slug', $this->argument('organization'))->first();
        $subscription = $organization === null ? null : Subscription::query()->with('plan')->where('organization_id', $organization->id)->first();

        if ($subscription?->provider_subscription_id === null || $subscription->provider_customer_id === null || $subscription->interval === null) {
            $this->error('Deze organisatie heeft geen lopend (fake) abonnement.');

            return self::FAILURE;
        }

        $id = $gateway->renewal(
            $subscription->provider_customer_id,
            $subscription->provider_subscription_id,
            $subscription->plan->priceCents($subscription->interval) ?? 0,
            $subscription->plan->currency,
            ! $this->option('failed'),
        );

        $this->info("Betaling {$id}: ".$process->handle($id));

        return self::SUCCESS;
    }
}
