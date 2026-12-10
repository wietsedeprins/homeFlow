<?php

namespace App\Http\Controllers\Billing;

use App\Domain\Billing\Actions\ExportOrganizationData;
use App\Domain\Billing\Actions\ManageSubscription;
use App\Domain\Billing\Actions\ProcessPayment;
use App\Domain\Billing\Entitlements;
use App\Domain\Billing\Enums\BillingInterval;
use App\Domain\Billing\Enums\BillingState;
use App\Domain\Billing\Enums\PlanLimit;
use App\Domain\Billing\Gateways\BillingProviderException;
use App\Domain\Organizations\Enums\OrganizationPermission;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Organizations\ResolvesCurrentMembership;
use App\Models\OrganizationMember;
use App\Models\Payment;
use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The subscription page of the current organization (ADR 0014). Owners and admins only; every
 * other member gets 403. Payment status is never taken from the browser: the return page asks
 * the provider again.
 */
class BillingController extends Controller
{
    use ResolvesCurrentMembership;

    public function __construct(private readonly Entitlements $entitlements) {}

    public function show(Request $request): Response
    {
        $membership = $this->billingMembership($request);
        $organization = $membership->organization;
        $subscription = $this->entitlements->subscription($organization);
        $subscription->load('plan.features');
        $state = $subscription->state();

        $plans = Plan::query()->available()->with('features')->get();

        return Inertia::render('Organizations/Billing', [
            'subscription' => [
                'planName' => $subscription->plan->name,
                'planKey' => $subscription->plan->key,
                'state' => $state->value,
                'stateLabel' => $state->label(),
                'isTrial' => $subscription->status->value === 'trialing',
                'interval' => $subscription->interval?->value,
                'intervalLabel' => $subscription->interval?->label(),
                'trialEndsAt' => $subscription->trial_ends_at?->toIso8601String(),
                'currentPeriodEndsAt' => $subscription->current_period_ends_at?->toIso8601String(),
                'graceEndsAt' => $subscription->grace_ends_at?->toIso8601String(),
                'cancelledAt' => $subscription->cancelled_at?->toIso8601String(),
                'usableUntil' => $subscription->usableUntil()?->toIso8601String(),
                'isRenewing' => $subscription->isRenewing(),
            ],
            'usage' => array_map(fn (PlanLimit $limit) => [
                'key' => $limit->value,
                'label' => $limit->label(),
                'used' => $this->entitlements->usage($organization, $limit),
                'limit' => $subscription->plan->limit($limit),
            ], PlanLimit::cases()),
            'plans' => array_values($plans->map(fn (Plan $plan) => [
                'id' => $plan->id,
                'key' => $plan->key,
                'name' => $plan->name,
                'description' => $plan->description,
                'monthlyPriceCents' => $plan->monthly_price_cents,
                'yearlyPriceCents' => $plan->yearly_price_cents,
                'currency' => $plan->currency,
                'isCurrent' => $plan->id === $subscription->plan_id,
                'limits' => array_map(fn (PlanLimit $limit) => [
                    'key' => $limit->value,
                    'label' => $limit->label(),
                    'value' => $plan->limit($limit),
                ], PlanLimit::cases()),
                'exceeded' => array_map(fn (PlanLimit $limit) => $limit->label(), $this->entitlements->exceededOn($organization, $plan)),
            ])->all()),
            'payments' => array_values($subscription->payments()->with('plan')->latest()->limit(10)->get()
                ->map(fn (Payment $payment) => [
                    'id' => $payment->id,
                    'date' => ($payment->paid_at ?? $payment->created_at)->toIso8601String(),
                    'planName' => $payment->plan->name,
                    'amountCents' => $payment->amount_cents,
                    'currency' => $payment->currency,
                    'status' => $payment->status,
                    'statusLabel' => self::paymentStatusLabel($payment->status),
                ])->all()),
            'intervalOptions' => BillingInterval::options(),
            'can' => [
                'checkout' => ! ($subscription->isRenewing() && $state === BillingState::Active),
                'changePlan' => $subscription->isRenewing() && $state === BillingState::Active,
                'cancel' => $subscription->isRenewing(),
            ],
        ]);
    }

    public function checkout(Request $request, ManageSubscription $manage): HttpResponse
    {
        $membership = $this->billingMembership($request);
        $validated = $request->validate([
            'plan' => ['required', 'string', Rule::exists('plans', 'key')->where('is_active', true)],
            'interval' => ['required', Rule::enum(BillingInterval::class)],
        ]);

        $plan = Plan::query()->where('key', $validated['plan'])->firstOrFail();

        try {
            $url = $manage->checkout($membership, $plan, BillingInterval::from($request->string('interval')->toString()));
        } catch (BillingProviderException) {
            throw ValidationException::withMessages(['plan' => 'De betaalprovider is nu niet bereikbaar. Probeer het later opnieuw.']);
        }

        // An external page: a full browser redirect, not an Inertia visit.
        return Inertia::location($url);
    }

    public function changePlan(Request $request, ManageSubscription $manage): RedirectResponse
    {
        $membership = $this->billingMembership($request);
        $validated = $request->validate([
            'plan' => ['required', 'string', Rule::exists('plans', 'key')->where('is_active', true)],
        ]);

        try {
            $manage->changePlan($membership, Plan::query()->where('key', $validated['plan'])->firstOrFail());
        } catch (BillingProviderException) {
            throw ValidationException::withMessages(['plan' => 'De betaalprovider is nu niet bereikbaar. Probeer het later opnieuw.']);
        }

        return back()->with('success', 'Je abonnement is gewijzigd. De nieuwe prijs geldt vanaf de volgende betaling.');
    }

    public function cancel(Request $request, ManageSubscription $manage): RedirectResponse
    {
        $membership = $this->billingMembership($request);

        try {
            $manage->cancel($membership);
        } catch (BillingProviderException) {
            throw ValidationException::withMessages(['plan' => 'De betaalprovider is nu niet bereikbaar. Probeer het later opnieuw.']);
        }

        return back()->with('success', 'Je abonnement is opgezegd. Je kan verder werken tot het einde van de betaalde periode.');
    }

    /** Back from the checkout. Asks the provider for the status; the URL itself proves nothing. */
    public function returned(Request $request, string $payment, ProcessPayment $process): RedirectResponse
    {
        $membership = $this->billingMembership($request);
        $record = Payment::query()
            ->where('organization_id', $membership->organization_id)
            ->findOrFail($payment);

        if ($record->provider_payment_id !== null && $record->isOpen()) {
            try {
                $process->handle($record->provider_payment_id);
            } catch (BillingProviderException) {
                // The webhook will follow; the page shows the status as far as we know it.
            }
        }

        $status = $record->refresh()->status;

        return redirect()->route('organization.billing.show')->with(...match ($status) {
            'paid' => ['success', 'Bedankt! Je abonnement is actief.'],
            'open', 'pending', 'authorized' => ['success', 'We wachten nog op de bevestiging van je betaling. Ververs deze pagina binnen enkele minuten.'],
            default => ['error', 'De betaling is niet gelukt. Je kan het opnieuw proberen.'],
        });
    }

    public function export(Request $request, ExportOrganizationData $export): BinaryFileResponse
    {
        $membership = $this->billingMembership($request);
        $path = $export->handle($membership);
        $name = 'homeflow-export-'.Str::slug($membership->organization->name).'-'.now()->format('Y-m-d').'.zip';

        return response()->download($path, $name, ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    private function billingMembership(Request $request): OrganizationMember
    {
        $membership = $this->currentMembership($request);
        abort_unless($membership->role->can(OrganizationPermission::ManageBilling), 403, 'Alleen een eigenaar of beheerder beheert het abonnement.');

        return $membership;
    }

    private static function paymentStatusLabel(string $status): string
    {
        return match ($status) {
            'paid' => 'Betaald',
            'failed' => 'Mislukt',
            'expired' => 'Verlopen',
            'canceled' => 'Geannuleerd',
            default => 'In behandeling',
        };
    }
}
