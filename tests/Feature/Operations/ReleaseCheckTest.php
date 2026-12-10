<?php

use App\Domain\Operations\ReleaseCheck;

function productionReadyConfig(): void
{
    app()->detectEnvironment(fn () => 'production');
    config([
        'app.debug' => false,
        'app.url' => 'https://app.homeflow.example',
        'session.secure' => true,
        'session.driver' => 'redis',
        'trustedproxy.proxies' => '*',
        'queue.default' => 'redis',
        'filesystems.disks.documents.driver' => 's3',
        'filesystems.disks.backups.driver' => 's3',
        'homeflow.backup.age_recipient' => 'age1examplerecipient',
        'homeflow.health.token' => str_repeat('a', 64),
        'mail.default' => 'smtp',
        'mail.mailers.smtp.host' => 'smtp.mailprovider.example',
        'mail.from.address' => 'no-reply@homeflow.example',
        'homeflow.billing.driver' => 'mollie',
        'homeflow.malware.driver' => 'clamav',
        'services.mollie.key' => 'live_examplekeyonlyfortests',
    ]);
}

it('passes for a complete production configuration', function () {
    productionReadyConfig();

    expect(collect(app(ReleaseCheck::class)->results())->where('ok', false)->pluck('check')->all())->toBe([]);
    $this->artisan('homeflow:release-check')->assertSuccessful();
});

it('blocks a release with debug on, local documents, no backups or a test key in production', function () {
    productionReadyConfig();
    config([
        'app.debug' => true,
        'filesystems.disks.documents.driver' => 'local',
        'homeflow.backup.age_recipient' => '',
        'services.mollie.key' => 'test_examplekey',
    ]);

    expect(collect(app(ReleaseCheck::class)->results())->where('ok', false)->pluck('check')->all())->toBe([
        'APP_DEBUG is off',
        'Documents are in private object storage',
        'Backups are encrypted and offsite',
        'Mollie live key in production',
    ]);
    $this->artisan('homeflow:release-check')->assertFailed();
});

it('requires a test key on staging and fails on the local development defaults', function () {
    productionReadyConfig();
    app()->detectEnvironment(fn () => 'staging');

    expect(collect(app(ReleaseCheck::class)->results())->where('ok', false)->pluck('check')->all())->toBe(['Mollie test key outside production']);

    app()->detectEnvironment(fn () => 'testing');
    config(['mail.mailers.smtp.host' => 'mailpit', 'homeflow.health.token' => '']);

    expect(collect(app(ReleaseCheck::class)->results())->where('ok', false)->count())->toBeGreaterThan(3);
});

it('never prints secret values', function () {
    productionReadyConfig();
    config(['app.debug' => true]);

    $this->artisan('homeflow:release-check')
        ->doesntExpectOutputToContain('live_examplekeyonlyfortests')
        ->doesntExpectOutputToContain(str_repeat('a', 64))
        ->assertFailed();
});
