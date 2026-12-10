<?php

namespace App\Http\Controllers;

use App\Domain\Operations\HealthReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Detailed health for an external uptime monitor (ADR 0015). Requires the bearer token from
 * HOMEFLOW_HEALTH_TOKEN; without a configured token the endpoint does not exist. Answers 503 when
 * any check fails, so the monitor alerts.
 */
class HealthDetailsController extends Controller
{
    public function __invoke(Request $request, HealthReport $report): JsonResponse
    {
        $token = config()->string('homeflow.health.token', '');
        $given = (string) $request->bearerToken();

        abort_if($token === '' || ! hash_equals($token, $given), 404);

        $checks = $report->checks();
        $healthy = HealthReport::healthy($checks);

        return response()
            ->json([
                'status' => $healthy ? 'ok' : 'fail',
                'checked_at' => now()->toIso8601String(),
                'checks' => $checks,
            ], $healthy ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }
}
