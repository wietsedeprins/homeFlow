<?php

namespace App\Providers;

use App\Domain\Billing\Gateways\FakeGateway;
use App\Domain\Billing\Gateways\MollieGateway;
use App\Domain\Billing\Gateways\PaymentGateway;
use App\Domain\Documents\Scanning\ClamdScanner;
use App\Domain\Documents\Scanning\FakeScanner;
use App\Domain\Documents\Scanning\MalwareScanner;
use App\Domain\Organizations\OrganizationContext;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One instance per request (also correct under long-running workers).
        $this->app->scoped(OrganizationContext::class);

        // Payment provider (ADR 0014). The fake driver never runs in production.
        $this->app->singleton(FakeGateway::class, fn () => new FakeGateway(cache()->store()));
        $this->app->singleton(PaymentGateway::class, function (): PaymentGateway {
            if (config('homeflow.billing.driver') === 'mollie') {
                $key = config('services.mollie.key');

                return new MollieGateway(is_string($key) ? $key : '', config()->string('services.mollie.base_url'));
            }

            if ($this->app->isProduction()) {
                throw new \RuntimeException('HOMEFLOW_BILLING_DRIVER=fake is not allowed in production.');
            }

            return $this->app->make(FakeGateway::class);
        });

        // Malware scanner (ADR 0017). The fake scanner never runs in production.
        $this->app->singleton(MalwareScanner::class, function (): MalwareScanner {
            if (config('homeflow.malware.driver') === 'clamav') {
                return new ClamdScanner(
                    config()->string('homeflow.malware.clamav.host'),
                    config()->integer('homeflow.malware.clamav.port'),
                    config()->integer('homeflow.malware.clamav.timeout'),
                );
            }

            if ($this->app->isProduction()) {
                throw new \RuntimeException('HOMEFLOW_MALWARE_DRIVER=fake is not allowed in production.');
            }

            return new FakeScanner;
        });
    }

    public function boot(): void
    {
        self::pinRootUrl($this->app->environment(['production', 'staging']));

        // Fail loudly in development on lazy loading, silently discarded attributes and
        // missing attributes, instead of hiding bugs.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Length over composition rules (NIST SP 800-63B). Breached-password checks follow
        // once an external lookup is approved (privacy decision).
        Password::defaults(fn () => Password::min(12)->max(255));

        // Public marketing API (ADR 0018): per IP, plus a global cap on demo requests so a
        // botnet cannot flood the sales inbox.
        RateLimiter::for('marketing-read', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('demo-requests', fn (Request $request) => [
            Limit::perHour(5)->by('demo:'.$request->ip()),
            Limit::perDay(200)->by('demo:all'),
        ]);

        RateLimiter::for('invitations', function (Request $request) {
            $user = $request->user();

            return Limit::perHour(30)->by($user instanceof User ? $user->id : $request->ip());
        });

        // Invitation links carry a 64-character random token; this only slows down guessing.
        // Documents (Sprint 5): generous for normal use, limits scraping and storage abuse.
        RateLimiter::for('document-uploads', function (Request $request) {
            $user = $request->user();

            return Limit::perHour(100)->by($user instanceof User ? $user->id : $request->ip());
        });

        RateLimiter::for('document-downloads', function (Request $request) {
            $user = $request->user();

            return Limit::perMinute(120)->by($user instanceof User ? $user->id : $request->ip());
        });

        // Public QR pages (Sprint 6): enough for a person scanning, stops token guessing.
        // Billing (Sprint 10): checkout and plan changes per user; provider webhooks per IP.
        RateLimiter::for('billing', function (Request $request) {
            $user = $request->user();

            return Limit::perHour(30)->by($user instanceof User ? $user->id : $request->ip());
        });

        RateLimiter::for('billing-webhook', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));

        RateLimiter::for('qr-scan', function (Request $request) {
            return Limit::perMinute(30)->by($request->ip());
        });

        RateLimiter::for('invitation-token', function (Request $request) {
            return Limit::perMinute(20)->by($request->ip());
        });
    }

    /**
     * Links in e-mails (password reset, verification, invitations) always point to APP_URL, never
     * to whatever Host or X-Forwarded-Host header a request carried (pentest finding PT-02).
     */
    public static function pinRootUrl(bool $enabled): void
    {
        if (! $enabled) {
            return;
        }

        $url = config()->string('app.url');
        URL::forceRootUrl($url);

        if (str_starts_with($url, 'https://')) {
            URL::forceScheme('https');
        }
    }
}
