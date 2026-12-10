<?php

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\URL;

/*
 * Pentest finding PT-02: on staging and production, links are built from APP_URL, not from the
 * Host or X-Forwarded-Host header of the request (password reset poisoning).
 */

afterEach(function () {
    URL::forceRootUrl(null);
    URL::forceScheme(null);
});

it('builds links from APP_URL on staging and production, whatever the request host', function () {
    config(['app.url' => 'https://app.homeflow.test', 'trustedproxy.proxies' => '*']);
    AppServiceProvider::pinRootUrl(true);

    $this->withHeaders(['Host' => 'evil.example', 'X-Forwarded-Host' => 'evil.example'])
        ->get('/up');

    expect(url('/reset-password/token'))->toBe('https://app.homeflow.test/reset-password/token')
        ->and(route('login'))->toBe('https://app.homeflow.test/login');
});

it('leaves local development alone', function () {
    AppServiceProvider::pinRootUrl(false);

    $this->withHeaders(['Host' => 'localhost:8000'])->get('/up');

    expect(url('/x'))->toBe('http://localhost:8000/x');
});
