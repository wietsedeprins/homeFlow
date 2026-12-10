<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Readiness check: confirms the application can reach its database and cache store.
 *
 * Liveness (is PHP responding at all?) is covered by Laravel's built-in /up route.
 * The response deliberately exposes only check names and ok/fail: no versions,
 * hostnames or exception messages. Failure details go to the application log.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->check('database', fn () => DB::connection()->select('select 1')),
            'cache' => $this->check('cache', function () {
                $key = 'health-check:'.Str::random(16);
                Cache::put($key, 'ok', 10);
                $value = Cache::pull($key);

                if ($value !== 'ok') {
                    throw new \RuntimeException('Cache round-trip returned an unexpected value.');
                }
            }),
        ];

        $healthy = ! in_array('fail', $checks, true);

        return response()
            ->json([
                'status' => $healthy ? 'ok' : 'fail',
                'checks' => $checks,
            ], $healthy ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }

    private function check(string $name, callable $probe): string
    {
        try {
            $probe();

            return 'ok';
        } catch (Throwable $e) {
            Log::warning('Health check failed.', [
                'check' => $name,
                'exception' => $e::class,
            ]);

            return 'fail';
        }
    }
}
