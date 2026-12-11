<?php

use App\Domain\Marketing\Notifications\DemoRequestReceived;
use App\Models\DemoRequest;
use App\Models\Plan;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

/*
 * Public API for the separately hosted marketing site (ADR 0018).
 */

beforeEach(function () {
    config([
        'cors.allowed_origins' => ['https://www.homeflow.test'],
        'homeflow.marketing.sales_email' => 'sales@homeflow.test',
    ]);
    Notification::fake();
});

function validDemoRequest(array $overrides = []): array
{
    return [
        'name' => 'Testpersoon',
        'email' => 'Demo@Example.TEST',
        'company' => 'Testinstallaties',
        'phone' => '+32 470 00 00 00',
        'sector' => 'heating',
        'message' => "Wij plaatsen warmtepompen.\nGraag een demo.",
        ...$overrides,
    ];
}

it('lists the active plans from the billing records, without anything private', function () {
    Plan::query()->where('key', 'pro')->update(['is_active' => false]);

    $this->getJson('/api/public/plans')
        ->assertOk()
        ->assertHeader('Cache-Control', 'max-age=300, public')
        ->assertJsonPath('trialDays', 14)
        ->assertJsonPath('plans.0.key', 'starter')
        ->assertJsonPath('plans.0.monthlyPriceCents', 2900)
        ->assertJsonCount(1, 'plans')
        ->assertJsonMissingPath('plans.0.id')
        ->assertJsonStructure(['plans' => [['key', 'name', 'limits' => [['key', 'label', 'value']]]], 'sectors', 'registerUrl']);
});

it('stores a demo request and mails the sales address', function () {
    $this->postJson('/api/public/demo-requests', validDemoRequest())
        ->assertStatus(202)
        ->assertJson(['status' => 'received']);

    $request = DemoRequest::query()->sole();
    expect($request->email)->toBe('demo@example.test')
        ->and($request->sector->value)->toBe('heating');

    Notification::assertSentTo(
        new AnonymousNotifiable,
        DemoRequestReceived::class,
        fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'sales@homeflow.test',
    );
});

it('validates the demo request', function (array $overrides, string $field) {
    $this->postJson('/api/public/demo-requests', validDemoRequest($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(DemoRequest::query()->count())->toBe(0);
})->with([
    'no name' => [['name' => ''], 'name'],
    'bad e-mail' => [['email' => 'geen-adres'], 'email'],
    'header injection in company' => [['company' => "Bedrijf\r\nBcc: x@example.test"], 'company'],
    'header injection in name' => [['name' => "Naam\nX"], 'name'],
    'unknown sector' => [['sector' => 'hacking'], 'sector'],
    'letters in phone' => [['phone' => '<script>'], 'phone'],
    'long message' => [['message' => str_repeat('a', 2001)], 'message'],
]);

it('silently drops requests that fill in the honeypot', function () {
    $this->postJson('/api/public/demo-requests', validDemoRequest(['website' => 'https://spam.example']))
        ->assertStatus(202);

    expect(DemoRequest::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

it('rate limits demo requests per IP', function () {
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/public/demo-requests', validDemoRequest(['email' => "demo{$i}@example.test"]))->assertStatus(202);
    }

    $this->postJson('/api/public/demo-requests', validDemoRequest())->assertTooManyRequests();
    expect(DemoRequest::query()->count())->toBe(5);
});

it('allows only the marketing origin, without cookies', function () {
    $this->withHeaders(['Origin' => 'https://www.homeflow.test'])
        ->getJson('/api/public/plans')
        ->assertHeader('Access-Control-Allow-Origin', 'https://www.homeflow.test')
        ->assertHeaderMissing('Access-Control-Allow-Credentials')
        ->assertHeaderMissing('Set-Cookie');

    // Another origin never gets itself echoed back, so the browser blocks it.
    $evil = $this->withHeaders(['Origin' => 'https://evil.example'])->getJson('/api/public/plans');
    expect($evil->headers->get('Access-Control-Allow-Origin'))->not->toBe('https://evil.example');

    // The app itself is never opened up to other origins.
    $this->withHeaders(['Origin' => 'https://www.homeflow.test'])
        ->get('/login')
        ->assertHeaderMissing('Access-Control-Allow-Origin');
});

it('answers a CORS preflight for the demo form', function () {
    $this->call('OPTIONS', '/api/public/demo-requests', server: [
        'HTTP_ORIGIN' => 'https://www.homeflow.test',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type',
    ])->assertNoContent()
        ->assertHeader('Access-Control-Allow-Origin', 'https://www.homeflow.test');
});

it('sets security headers on the public API', function () {
    $this->getJson('/api/public/plans')->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('deletes demo requests after the retention period', function () {
    config(['homeflow.marketing.retention_days' => 30]);
    $this->postJson('/api/public/demo-requests', validDemoRequest())->assertStatus(202);
    DemoRequest::query()->update(['created_at' => now()->subDays(31)]);
    $this->postJson('/api/public/demo-requests', validDemoRequest(['email' => 'recent@example.test']))->assertStatus(202);

    $this->artisan('model:prune', ['--model' => [DemoRequest::class]])->assertSuccessful();

    expect(DemoRequest::query()->pluck('email')->all())->toBe(['recent@example.test']);
});

it('shows what the visitor typed literally in the mail, without links or formatting', function () {
    $this->postJson('/api/public/demo-requests', validDemoRequest([
        'company' => 'Bedrijf [klik hier](https://phishing.example)',
        'message' => '**Dringend** <b>vet</b> ![x](https://tracker.example/p.png)',
    ]))->assertStatus(202);

    $html = (string) (new DemoRequestReceived(DemoRequest::query()->sole()))->toMail(new AnonymousNotifiable)->render();

    expect($html)->not->toContain('href="https://phishing.example')
        ->not->toContain('<img')
        ->not->toContain('<strong>Dringend')
        ->not->toContain('<b>vet</b>')
        ->toContain('klik hier');
});
