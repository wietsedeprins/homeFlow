<?php

namespace App\Domain\Operations;

use App\Domain\Documents\DocumentSettings;
use Illuminate\Support\Str;

/**
 * Configuration checks before (and after) a staging or production release (ADR 0015, release
 * checklist). Reads configuration only: it changes nothing and never prints secret values.
 */
class ReleaseCheck
{
    /**
     * @return list<array{check: string, ok: bool, advice: string}>
     */
    public function results(): array
    {
        $production = app()->isProduction();
        $url = config()->string('app.url');
        $mollieKey = is_string(config('services.mollie.key')) ? config()->string('services.mollie.key') : '';
        $mailHost = is_string(config('mail.mailers.smtp.host')) ? config()->string('mail.mailers.smtp.host') : '';

        return [
            $this->check('APP_ENV is production or staging', app()->environment(['production', 'staging']), 'Zet APP_ENV=production (of staging).'),
            $this->check('APP_DEBUG is off', ! config()->boolean('app.debug'), 'Zet APP_DEBUG=false: anders toont een fout broncode en configuratie.'),
            $this->check('APP_KEY is set', Str::length(config()->string('app.key', '')) > 0, 'Genereer een APP_KEY (DEPLOYMENT.md).'),
            $this->check('APP_URL uses HTTPS', str_starts_with($url, 'https://'), 'Zet APP_URL op het https-adres.'),
            $this->check('Session cookies are secure', config()->boolean('session.secure') && config()->string('session.driver') === 'redis', 'Zet SESSION_SECURE_COOKIE=true en SESSION_DRIVER=redis.'),
            $this->check('Reverse proxy is trusted', filled(config('trustedproxy.proxies')), 'Zet TRUSTED_PROXIES (achter Caddy: *).'),
            $this->check('Queue runs on Redis', config()->string('queue.default') === 'redis', 'Zet QUEUE_CONNECTION=redis.'),
            $this->check('Documents are in private object storage', config()->string('filesystems.disks.'.DocumentSettings::disk().'.driver') === 's3', 'Zet DOCUMENTS_STORAGE=s3 met een private bucket.'),
            $this->check('Backups are encrypted and offsite', BackupSettings::enabled() && config()->string('filesystems.disks.'.BackupSettings::DISK.'.driver') === 's3', 'Zet BACKUP_AGE_RECIPIENT en BACKUP_STORAGE=s3.'),
            $this->check('Monitoring token is set', Str::length(config()->string('homeflow.health.token', '')) >= 32, 'Zet HOMEFLOW_HEALTH_TOKEN (minstens 32 tekens).'),
            $this->check('Mail goes to a real provider', config()->string('mail.default') === 'smtp' && ! in_array($mailHost, ['', 'mailpit', 'localhost', '127.0.0.1'], true), 'Zet MAIL_HOST en de SMTP-gegevens van de mailprovider.'),
            $this->check('Mail sender is not a test address', ! str_ends_with(config()->string('mail.from.address', ''), '.test'), 'Zet MAIL_FROM_ADDRESS op een adres van je eigen domein (SPF/DKIM).'),
            $this->check('Uploads are scanned by ClamAV', config()->string('homeflow.malware.driver') === 'clamav', 'Zet HOMEFLOW_MALWARE_DRIVER=clamav en start de clamav-service.'),
            $this->check('Billing uses Mollie', config()->string('homeflow.billing.driver') === 'mollie', 'Zet HOMEFLOW_BILLING_DRIVER=mollie.'),
            $this->check(
                $production ? 'Mollie live key in production' : 'Mollie test key outside production',
                str_starts_with($mollieKey, $production ? 'live_' : 'test_'),
                $production ? 'Productie gebruikt een live_-sleutel.' : 'Staging gebruikt altijd een test_-sleutel.',
            ),
        ];
    }

    /**
     * @return array{check: string, ok: bool, advice: string}
     */
    private function check(string $check, bool $ok, string $advice): array
    {
        return ['check' => $check, 'ok' => $ok, 'advice' => $advice];
    }
}
