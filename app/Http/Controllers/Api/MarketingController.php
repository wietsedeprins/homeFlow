<?php

namespace App\Http\Controllers\Api;

use App\Domain\Billing\Enums\PlanLimit;
use App\Domain\Marketing\Enums\Sector;
use App\Domain\Marketing\Notifications\DemoRequestReceived;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\DemoRequestRequest;
use App\Models\DemoRequest;
use App\Models\Plan;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Public endpoints for the separately hosted marketing site (ADR 0018). No session, no cookies,
 * nothing about customers: only the active plans (the same records the app bills with, so prices
 * are never duplicated in the site) and an anonymous demo request.
 */
class MarketingController extends Controller
{
    public function plans(): JsonResponse
    {
        $plans = Plan::query()->available()->with('features')->get();

        return response()->json([
            'trialDays' => config()->integer('homeflow.billing.trial_days'),
            'priceNote' => config()->string('homeflow.marketing.price_note'),
            'registerUrl' => url('/register'),
            'plans' => array_values($plans->map(fn (Plan $plan) => [
                'key' => $plan->key,
                'name' => $plan->name,
                'description' => $plan->description,
                'monthlyPriceCents' => $plan->monthly_price_cents,
                'yearlyPriceCents' => $plan->yearly_price_cents,
                'currency' => $plan->currency,
                'limits' => array_map(fn (PlanLimit $limit) => [
                    'key' => $limit->value,
                    'label' => $limit->label(),
                    'value' => $plan->limit($limit),
                ], PlanLimit::cases()),
            ])->all()),
            'sectors' => array_map(fn (Sector $sector) => ['value' => $sector->value, 'label' => $sector->label()], Sector::cases()),
        ])->header('Cache-Control', 'public, max-age=300');
    }

    public function demoRequest(DemoRequestRequest $request): JsonResponse
    {
        // Bots get the same answer as people, so they cannot tell the honeypot worked.
        if ($request->isSpam()) {
            Log::info('Demo request ignored (honeypot).');

            return response()->json(['status' => 'received'], 202);
        }

        $demoRequest = new DemoRequest;
        $demoRequest->forceFill([
            'name' => $request->string('name')->trim()->toString(),
            'email' => $request->string('email')->trim()->lower()->toString(),
            'company' => $request->string('company')->trim()->toString(),
            'phone' => $request->filled('phone') ? $request->string('phone')->trim()->toString() : null,
            'sector' => $request->enum('sector', Sector::class),
            'message' => $request->filled('message') ? $request->string('message')->trim()->toString() : null,
        ])->save();

        $salesEmail = config()->string('homeflow.marketing.sales_email');

        if ($salesEmail !== '') {
            Notification::route('mail', $salesEmail)->notify(new DemoRequestReceived($demoRequest));
        }

        // No personal data in the log.
        Log::info('Demo request received.', ['demo_request_id' => $demoRequest->id, 'sector' => $demoRequest->sector->value]);

        return response()->json(['status' => 'received'], 202);
    }
}
