<?php

namespace App\Http\Controllers\Billing;

use App\Domain\Billing\Actions\ProcessPayment;
use App\Domain\Billing\Gateways\BillingProviderException;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Mollie posts only "id=tr_..." and signs nothing (ADR 0014). We never trust the body: the
 * payment is fetched from Mollie with our API key, and processing is idempotent. Unknown ids
 * get 200 too, so the endpoint does not reveal which payments exist.
 */
class MollieWebhookController extends Controller
{
    public function __invoke(Request $request, ProcessPayment $process): Response
    {
        $id = $request->input('id');

        if (! is_string($id) || preg_match('/^tr_[A-Za-z0-9_]{4,64}$/', $id) !== 1) {
            return response('', 200);
        }

        try {
            $result = $process->handle($id);
        } catch (BillingProviderException $exception) {
            // Mollie retries on a non-2xx answer.
            Log::warning('Billing webhook could not reach the provider.', ['reason' => $exception->getMessage()]);

            return response('', 503);
        }

        Log::info('Billing webhook handled.', ['result' => $result]);

        return response('', 200);
    }
}
