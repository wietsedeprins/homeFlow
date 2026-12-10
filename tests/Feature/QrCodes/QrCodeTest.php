<?php

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Domain\QrCodes\Actions\ManageQrCode;
use App\Models\Asset;
use App\Models\AssetQrCode;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\PropertyMembership;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Sprint 6: QR codes on installations (ADR 0010).
 */

beforeEach(function () {
    $this->freezeSecond();
    [$this->property, $this->owner] = propertyWithOwner();
    $this->asset = Asset::factory()->for($this->property)->create(['name' => 'Warmtepomp', 'serial_number' => 'SN-GEHEIM-1']);
    $this->assetUrl = "/properties/{$this->property->id}/assets/{$this->asset->id}";
    $this->company = Organization::factory()->create();
});

function issueQr(User $user, Asset $asset): string
{
    return app(ManageQrCode::class)->issue($user, $asset)->token();
}

describe('tokens', function () {
    it('creates a random, URL-safe token that is stored only as a hash and encrypted', function () {
        $this->actingAs($this->owner)->post("{$this->assetUrl}/qr-code")->assertRedirect($this->assetUrl);

        $code = AssetQrCode::query()->sole();
        $token = $code->token();
        $raw = DB::table('asset_qr_codes')->where('id', $code->id)->first();

        expect($token)->toMatch('/^[A-Za-z0-9_-]{43}$/')
            ->and($token)->not->toContain($this->asset->id)
            ->and($raw->token_hash)->toBe(hash('sha256', $token))
            ->and($raw->token_encrypted)->not->toContain($token)
            ->and($code->toArray())->not->toHaveKey('token_hash')->not->toHaveKey('token_encrypted')
            ->and($code->url())->toEndWith("/q/{$token}");

        $log = AuditLog::query()->where('event', AuditEvent::QR_CODE_CREATED)->sole();
        expect(json_encode($log->metadata))->not->toContain($token);
    });

    it('never produces the same token twice', function () {
        $tokens = collect(range(1, 50))->map(fn () => ManageQrCode::newToken());

        expect($tokens->unique())->toHaveCount(50);
    });

    it('renews: the old code stops working, only one code is active', function () {
        $old = issueQr($this->owner, $this->asset);

        $this->actingAs($this->owner)->post("{$this->assetUrl}/qr-code")->assertRedirect();
        $new = AssetQrCode::query()->active()->sole()->token();

        expect($new)->not->toBe($old)
            ->and(AssetQrCode::query()->count())->toBe(2)
            ->and(AuditLog::query()->where('event', AuditEvent::QR_CODE_REVOKED)->sole()->metadata['reason'])->toBe('renewed');
        $this->get("/q/{$old}")->assertNotFound();
        $this->get("/q/{$new}")->assertOk();
    });

    it('enforces one active code per installation in the database', function () {
        issueQr($this->owner, $this->asset);
        $code = new AssetQrCode;
        $code->asset_id = $this->asset->id;
        $code->property_id = $this->property->id;
        $code->token_hash = str_repeat('a', 64);
        $code->token_encrypted = 'x';
        $code->save();
    })->throws(UniqueConstraintViolationException::class);

    it('revokes: scanning shows "not valid" right away', function () {
        $token = issueQr($this->owner, $this->asset);

        $this->actingAs($this->owner)->delete("{$this->assetUrl}/qr-code")->assertRedirect($this->assetUrl);

        $this->get("/q/{$token}")->assertNotFound()->assertInertia(fn (Assert $page) => $page->component('QrCodes/Scan')->where('valid', false));
        expect(AuditLog::query()->where('event', AuditEvent::QR_CODE_REVOKED)->sole()->metadata['reason'])->toBe('revoked');
    });
});

describe('public page', function () {
    beforeEach(function () {
        $this->token = issueQr($this->owner, $this->asset);
    });

    it('shows only the category without login, with privacy headers, and counts the scan', function () {
        $response = $this->get("/q/{$this->token}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('QrCodes/Scan')
                ->where('valid', true)
                ->where('categoryName', 'Andere installatie')
                ->where('isLoggedIn', false)
                ->missing('asset')
                ->missing('property'));

        $body = $response->getContent();
        expect($body)->not->toContain('Warmtepomp')
            ->not->toContain('SN-GEHEIM-1')
            ->not->toContain($this->property->street)
            ->not->toContain($this->property->id)
            ->not->toContain($this->asset->id)
            ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer')
            ->and($response->headers->get('X-Robots-Tag'))->toContain('noindex')
            ->and($response->headers->get('Cache-Control'))->toContain('no-store');

        $code = AssetQrCode::query()->sole();
        expect($code->scan_count)->toBe(1)
            ->and($code->last_scanned_at?->toIso8601String())->toBe(now()->toIso8601String());
    });

    it('treats unknown, malformed and guessed tokens alike', function (string $token) {
        $this->get("/q/{$token}")->assertNotFound();
    })->with([
        'unknown' => [str_repeat('A', 43)],
        'too short' => ['abc'],
        'with a dot' => [str_repeat('a', 42).'.'],
    ]);

    it('does not accept the database id as token', function () {
        $code = AssetQrCode::query()->sole();

        $this->get("/q/{$code->id}")->assertNotFound();
        $this->get("/q/{$code->token_hash}")->assertNotFound();
    });

    it('is not valid while the installation or the property is archived', function (string $what) {
        $what === 'installation'
            ? $this->asset->forceFill(['archived_at' => now()])->save()
            : $this->actingAs($this->owner)->post("/properties/{$this->property->id}/archive");

        $this->get("/q/{$this->token}")->assertNotFound();
        expect(AssetQrCode::query()->sole()->scan_count)->toBe(0);
    })->with(['installation', 'property']);

    it('sends guests to login and brings people with access to the installation', function () {
        $this->get("/q/{$this->token}/open")->assertRedirect('/login');

        $resident = User::factory()->create();
        PropertyMembership::factory()->for($this->property)->for($resident)->create();

        $this->actingAs($resident)->get("/q/{$this->token}/open")->assertRedirect($this->assetUrl);
    });

    it('does not open the installation for a logged-in user without access', function (string $who) {
        $user = match ($who) {
            'stranger' => User::factory()->create(),
            'technician' => memberOf($this->company, OrganizationRole::Technician),
        };
        shareWith($this->property, $this->company, AccessPermission::Edit);

        $this->actingAs($user)->get("/q/{$this->token}/open")->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page->where('noAccess', true)->missing('asset'));
    })->with(['stranger', 'technician']);

    it('rate limits the public page per IP', function () {
        RateLimiter::clear('qr-scan');

        foreach (range(1, 30) as $i) {
            $this->get('/q/'.str_repeat('B', 43));
        }

        $this->get("/q/{$this->token}")->assertTooManyRequests();
    });
});

describe('management access', function () {
    it('shows the code and its token only to whoever may edit the property', function () {
        issueQr($this->owner, $this->asset);
        $resident = User::factory()->create();
        PropertyMembership::factory()->for($this->property)->for($resident)->create();

        $this->actingAs($this->owner)->get($this->assetUrl)->assertInertia(fn (Assert $page) => $page
            ->where('can.manageQrCode', true)
            ->where('qrCode.scanCount', 0)
            ->has('qrCode.image'));

        $this->actingAs($resident)->get($this->assetUrl)->assertInertia(fn (Assert $page) => $page
            ->where('can.manageQrCode', false)
            ->where('qrCode', null));
    });

    it('lets a company with an edit grant create, print and revoke, recorded for history', function () {
        $manager = memberOf($this->company, OrganizationRole::Manager);
        shareWith($this->property, $this->company, AccessPermission::Edit);

        $this->actingAs($manager)->post("{$this->assetUrl}/qr-code")->assertRedirect();
        $this->actingAs($manager)->get("{$this->assetUrl}/qr-code/print")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('QrCodes/Print')->has('qr.image'));
        $svg = $this->actingAs($manager)->get("{$this->assetUrl}/qr-code.svg")->assertOk();
        $this->actingAs($manager)->delete("{$this->assetUrl}/qr-code")->assertRedirect();

        expect($svg->headers->get('Content-Type'))->toContain('image/svg+xml')
            ->and($svg->headers->get('Content-Disposition'))->toContain('attachment')
            ->and($svg->getContent())->toContain('<svg')
            ->and(AssetQrCode::query()->sole()->created_by_organization_id)->toBe($this->company->id);
    });

    it('lets residents and view-only companies not manage the code', function (string $who) {
        issueQr($this->owner, $this->asset);
        if ($who === 'resident') {
            $user = User::factory()->create();
            PropertyMembership::factory()->for($this->property)->for($user)->create();
        } else {
            $user = memberOf($this->company, $who === 'viewer role' ? OrganizationRole::Viewer : OrganizationRole::Manager);
            shareWith($this->property, $this->company, $who === 'viewer role' ? AccessPermission::Edit : AccessPermission::View);
        }

        $this->actingAs($user)->post("{$this->assetUrl}/qr-code")->assertForbidden();
        $this->actingAs($user)->delete("{$this->assetUrl}/qr-code")->assertForbidden();
        $this->actingAs($user)->get("{$this->assetUrl}/qr-code.svg")->assertForbidden();
        $this->actingAs($user)->get("{$this->assetUrl}/qr-code/print")->assertForbidden();

        expect(AssetQrCode::query()->active()->count())->toBe(1);
    })->with(['resident', 'view grant', 'viewer role']);

    it('gives technicians, other organizations and strangers a 404', function (string $who) {
        issueQr($this->owner, $this->asset);
        $user = match ($who) {
            'technician' => memberOf($this->company, OrganizationRole::Technician),
            'other organization' => memberOf(Organization::factory()->create(), OrganizationRole::Owner),
            'stranger' => User::factory()->create(),
        };
        shareWith($this->property, $this->company, AccessPermission::Edit);

        $this->actingAs($user)->post("{$this->assetUrl}/qr-code")->assertNotFound();
        $this->actingAs($user)->delete("{$this->assetUrl}/qr-code")->assertNotFound();
        $this->actingAs($user)->get("{$this->assetUrl}/qr-code.svg")->assertNotFound();
        $this->actingAs($user)->get("{$this->assetUrl}/qr-code/print")->assertNotFound();
    })->with(['technician', 'other organization', 'stranger']);

    it('returns 404 for an installation requested through another property', function () {
        [$otherProperty] = propertyWithOwner($this->owner);

        $this->actingAs($this->owner)->post("/properties/{$otherProperty->id}/assets/{$this->asset->id}/qr-code")->assertNotFound();
        expect(AssetQrCode::query()->count())->toBe(0);
    });

    it('stops a company from managing the code on the next request after the grant is revoked', function () {
        $manager = memberOf($this->company, OrganizationRole::Manager);
        $grant = shareWith($this->property, $this->company, AccessPermission::Edit);
        $this->actingAs($manager)->post("{$this->assetUrl}/qr-code")->assertRedirect();

        $this->actingAs($this->owner)->delete("/properties/{$this->property->id}/access-grants/{$grant->id}");

        $this->actingAs($manager)->get("{$this->assetUrl}/qr-code/print")->assertNotFound();
        $this->actingAs($manager)->delete("{$this->assetUrl}/qr-code")->assertNotFound();
    });

    it('does not create a code for an archived installation, but can still revoke one', function () {
        issueQr($this->owner, $this->asset);
        $this->asset->forceFill(['archived_at' => now()])->save();

        $this->actingAs($this->owner)->post("{$this->assetUrl}/qr-code")->assertForbidden();
        $this->actingAs($this->owner)->delete("{$this->assetUrl}/qr-code")->assertRedirect();

        expect(AssetQrCode::query()->active()->count())->toBe(0);
    });

    it('returns 404 for print and download when there is no active code', function () {
        $this->actingAs($this->owner)->get("{$this->assetUrl}/qr-code/print")->assertNotFound();
        $this->actingAs($this->owner)->get("{$this->assetUrl}/qr-code.svg")->assertNotFound();
    });
});
