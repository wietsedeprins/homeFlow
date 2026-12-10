<?php

use Illuminate\Support\Facades\Route;

it('sends security headers on web pages', function () {
    $this->get('/')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

it('sends no referrer from pages with a secret token in the URL', function () {
    $this->get('/invitations/'.str_repeat('a', 64))->assertHeader('Referrer-Policy', 'no-referrer');
    $this->get('/reset-password/'.str_repeat('a', 64).'?email=x@example.test')->assertHeader('Referrer-Policy', 'no-referrer');
});

it('sends a nonce-based content security policy that matches the page', function () {
    $response = $this->get('/login')->assertOk();

    $policy = (string) $response->headers->get('Content-Security-Policy');
    preg_match("/script-src 'self' 'nonce-([^']+)'/", $policy, $matches);

    expect($matches)->toHaveCount(2)
        ->and($policy)->toContain("object-src 'none'")
        ->and($policy)->toContain("frame-ancestors 'none'")
        ->and($policy)->toContain("style-src 'self' 'nonce-{$matches[1]}'")
        ->and($policy)->not->toContain('unsafe-inline')
        ->and($policy)->not->toContain('unsafe-eval')
        ->and($response->getContent())->toContain('<meta name="csp-nonce" content="'.$matches[1].'">');

    // A new nonce on every request.
    expect((string) $this->get('/login')->headers->get('Content-Security-Policy'))->not->toBe($policy);
});

it('sends HSTS only over HTTPS and a restrictive permissions policy', function () {
    $this->get('/login')
        ->assertHeaderMissing('Strict-Transport-Security')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');

    $this->get('https://localhost/login')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});

it('trusts the reverse proxy only when configured', function () {
    $headers = ['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https'];

    $this->get('/login', $headers)->assertHeaderMissing('Strict-Transport-Security');

    config(['trustedproxy.proxies' => '*']);
    $this->get('/login', $headers)->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});

it('keeps the strict policy of document previews', function () {
    // DocumentController sets a sandboxed policy on previews; the middleware must not replace it.
    $policy = "default-src 'none'; sandbox";
    Route::middleware('web')->get('/__csp-test', fn () => response('x')->header('Content-Security-Policy', $policy));

    $this->get('/__csp-test')->assertHeader('Content-Security-Policy', $policy);
});
