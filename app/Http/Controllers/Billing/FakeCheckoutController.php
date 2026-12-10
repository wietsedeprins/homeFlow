<?php

namespace App\Http\Controllers\Billing;

use App\Domain\Billing\Gateways\FakeGateway;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Local stand-in for Mollie's checkout (driver "fake", never in production). Lets a developer
 * pay or fail a payment and then returns to the app, which asks the gateway for the status.
 */
class FakeCheckoutController extends Controller
{
    public function show(string $payment, FakeGateway $gateway): Response
    {
        $data = $gateway->getPayment($payment);
        abort_if($data === null || $data->status !== 'open', 404);

        return Inertia::render('Billing/FakeCheckout', [
            'paymentId' => $data->id,
            'amountCents' => $data->amountCents,
            'currency' => $data->currency,
        ]);
    }

    public function settle(Request $request, string $payment, FakeGateway $gateway): RedirectResponse|\Symfony\Component\HttpFoundation\Response
    {
        $request->validate(['status' => ['required', 'in:paid,failed,canceled']]);
        $redirect = $gateway->settle($payment, $request->string('status')->toString());
        abort_if($redirect === null, 404);

        return Inertia::location($redirect);
    }
}
