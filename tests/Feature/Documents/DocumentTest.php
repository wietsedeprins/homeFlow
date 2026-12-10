<?php

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Organization;
use App\Models\PropertyMembership;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Sprint 5: private documents (ADR 0004, ADR 0009). Files are fictitious; the bytes only carry the
 * signature that content detection (finfo) looks at.
 */

beforeEach(function () {
    $this->freezeSecond();
    Storage::fake('documents');
    [$this->property, $this->owner] = propertyWithOwner();
    $this->url = "/properties/{$this->property->id}/documents";
});

function fakeFile(string $name, string $kind): UploadedFile
{
    $content = match ($kind) {
        'pdf' => "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n",
        'png' => (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='),
        'jpg' => "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00".str_repeat("\x00", 64)."\xFF\xD9",
        'webp' => 'RIFF'.pack('V', 26).'WEBPVP8 '.pack('V', 14).str_repeat("\x00", 14),
        'heic' => "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00mif1heic".str_repeat("\x00", 32),
        'exe' => "MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xFF\xFF\x00\x00".str_repeat("\x00", 100),
        'html' => '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>',
    };

    return UploadedFile::fake()->createWithContent($name, $content);
}

function documentInput(array $overrides = []): array
{
    return [
        'file' => fakeFile('factuur-ketel.pdf', 'pdf'),
        'title' => 'Factuur onderhoud ketel',
        'document_type' => 'invoice',
        'document_date' => '2026-03-15',
        'visibility' => 'all',
        ...$overrides,
    ];
}

describe('uploading', function () {
    it('stores the file privately under a random key, with metadata and an audit entry without names', function () {
        $this->actingAs($this->owner)->post($this->url, documentInput())->assertRedirect();

        $document = Document::query()->sole();
        $content = Storage::disk('documents')->get($document->storage_key);

        expect($document->property_id)->toBe($this->property->id)
            ->and($document->title)->toBe('Factuur onderhoud ketel')
            ->and($document->document_type->value)->toBe('invoice')
            ->and($document->mime_type)->toBe('application/pdf')
            ->and($document->original_filename)->toBe('factuur-ketel.pdf')
            ->and($document->size_bytes)->toBe(strlen((string) $content))
            ->and($document->checksum_sha256)->toBe(hash('sha256', (string) $content))
            ->and($document->uploaded_by_user_id)->toBe($this->owner->id)
            ->and($document->uploaded_by_organization_id)->toBeNull()
            ->and($document->storage_key)->toMatch('/^[0-9a-f-]{36}\/[0-9a-f]{64}$/')
            ->and($document->storage_key)->not->toContain('factuur');

        $log = AuditLog::query()->where('event', AuditEvent::DOCUMENT_UPLOADED)->sole();
        expect(json_encode($log->metadata))->not->toContain('factuur')->not->toContain('Factuur');
    });

    it('accepts photos and records the type read from the content', function (string $name, string $kind, string $mime) {
        $this->actingAs($this->owner)->post($this->url, documentInput(['file' => fakeFile($name, $kind), 'document_type' => 'photo']))
            ->assertSessionHasNoErrors();

        expect(Document::query()->sole()->mime_type)->toBe($mime);
    })->with([
        'jpg' => ['foto.jpg', 'jpg', 'image/jpeg'],
        'jpeg in capitals' => ['FOTO.JPEG', 'jpg', 'image/jpeg'],
        'png' => ['plan.png', 'png', 'image/png'],
        'webp' => ['foto.webp', 'webp', 'image/webp'],
        'heic from a phone' => ['IMG_0001.HEIC', 'heic', 'image/heic'],
    ]);

    it('rejects files whose content or extension is not allowed, and stores nothing', function (string $name, string $kind) {
        $this->actingAs($this->owner)->post($this->url, documentInput(['file' => fakeFile($name, $kind)]))->assertSessionHasErrors('file');

        expect(Document::query()->count())->toBe(0)
            ->and(Storage::disk('documents')->allFiles())->toBe([]);
    })->with([
        'program renamed to .pdf' => ['factuur.pdf', 'exe'],
        'web page renamed to .pdf' => ['factuur.pdf', 'html'],
        'web page renamed to .jpg' => ['foto.jpg', 'html'],
        'image with a pdf extension' => ['factuur.pdf', 'png'],
        'program' => ['setup.exe', 'exe'],
        'web page' => ['pagina.html', 'html'],
        'no extension' => ['factuur', 'pdf'],
    ]);

    it('rejects files above the configured size', function () {
        config()->set('homeflow.documents.max_kb', 1);
        $file = UploadedFile::fake()->createWithContent('groot.pdf', fakeFile('x.pdf', 'pdf')->getContent().str_repeat(' ', 2048));

        $this->actingAs($this->owner)->post($this->url, documentInput(['file' => $file]))->assertSessionHasErrors(['file' => 'Het bestand is te groot (maximaal 0 MB).']);

        expect(Document::query()->count())->toBe(0);
    });

    it('requires a file and validates the details', function (array $input, string $field) {
        $this->actingAs($this->owner)->post($this->url, documentInput($input))->assertSessionHasErrors($field);
    })->with([
        'no file' => [['file' => null], 'file'],
        'unknown type' => [['document_type' => 'geheim'], 'document_type'],
        'unknown visibility' => [['visibility' => 'iedereen'], 'visibility'],
        'date in the future' => [['document_date' => '2099-01-01'], 'document_date'],
    ]);

    it('uses the file name as title when none is given and cleans the stored file name', function () {
        $this->actingAs($this->owner)->post($this->url, documentInput(['title' => '', 'file' => fakeFile('Keuring "gas" 2026.pdf', 'pdf')]))
            ->assertSessionHasNoErrors();

        $document = Document::query()->sole();
        expect($document->title)->toBe('Keuring "gas" 2026')
            ->and($document->original_filename)->toBe('Keuring gas 2026.pdf');
    });

    it('links a document to an installation of the same property only', function () {
        $asset = Asset::factory()->for($this->property)->create();
        $archivedAsset = Asset::factory()->for($this->property)->archived()->create();
        [$otherProperty] = propertyWithOwner($this->owner);
        $foreignAsset = Asset::factory()->for($otherProperty)->create();

        $this->actingAs($this->owner)->post($this->url, documentInput(['asset_id' => $foreignAsset->id]))->assertSessionHasErrors('asset_id');
        $this->actingAs($this->owner)->post($this->url, documentInput(['asset_id' => $archivedAsset->id]))->assertSessionHasErrors('asset_id');
        $this->actingAs($this->owner)->post($this->url, documentInput(['asset_id' => $asset->id]))->assertSessionHasNoErrors();

        expect(Document::query()->sole()->asset_id)->toBe($asset->id);

        $this->actingAs($this->owner)->get("/properties/{$this->property->id}/assets/{$asset->id}")
            ->assertInertia(fn (Assert $page) => $page->has('documents', 1)->where('can.createDocument', true));
    });

    it('updates the details and logs only field names', function () {
        $document = Document::factory()->for($this->property)->create(['title' => 'Oud']);

        $this->actingAs($this->owner)->put("{$this->url}/{$document->id}", [
            'title' => 'Garantie warmtepomp GEHEIM',
            'document_type' => 'warranty',
            'visibility' => 'owners',
        ])->assertRedirect("{$this->url}/{$document->id}");

        $document->refresh();
        $log = AuditLog::query()->where('event', AuditEvent::DOCUMENT_UPDATED)->sole();
        expect($document->title)->toBe('Garantie warmtepomp GEHEIM')
            ->and($document->visibility->value)->toBe('owners')
            ->and($log->metadata['fields'])->toContain('title', 'visibility')
            ->and(json_encode($log->metadata))->not->toContain('GEHEIM');
    });
});

describe('downloading', function () {
    beforeEach(function () {
        $this->document = Document::factory()->for($this->property)->create(['original_filename' => 'factuur.pdf']);
        $this->documentUrl = "{$this->url}/{$this->document->id}";
    });

    it('streams the file as an attachment after a policy check, and logs the download', function () {
        $response = $this->actingAs($this->owner)->get("{$this->documentUrl}/download")->assertOk();

        expect($response->streamedContent())->toBe(Storage::disk('documents')->get($this->document->storage_key))
            ->and($response->headers->get('Content-Disposition'))->toContain('attachment')->toContain('factuur.pdf')
            ->and($response->headers->get('Content-Type'))->toBe('application/pdf')
            ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
            ->and($response->headers->get('Cache-Control'))->toContain('no-store')
            ->and(AuditLog::query()->where('event', AuditEvent::DOCUMENT_DOWNLOADED)->sole()->metadata['inline'])->toBeFalse();
    });

    it('shows images inline in a sandbox and offers no preview for HEIC', function () {
        $this->actingAs($this->owner)->post($this->url, documentInput(['file' => fakeFile('foto.png', 'png')]));
        $this->actingAs($this->owner)->post($this->url, documentInput(['file' => fakeFile('foto.heic', 'heic')]));
        $png = Document::query()->where('mime_type', 'image/png')->sole();
        $heic = Document::query()->where('mime_type', 'image/heic')->sole();

        $response = $this->actingAs($this->owner)->get("{$this->url}/{$png->id}/preview")->assertOk();
        expect($response->headers->get('Content-Disposition'))->toContain('inline')
            ->and($response->headers->get('Content-Security-Policy'))->toContain('sandbox')
            ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');

        $this->actingAs($this->owner)->get("{$this->url}/{$heic->id}/preview")->assertNotFound();
        $this->actingAs($this->owner)->get("{$this->url}/{$heic->id}/download")->assertOk();
    });

    it('keeps the documents disk private: no public URL and no built-in file route', function () {
        $disk = config('filesystems.disks.documents');

        expect($disk['visibility'])->toBe('private')
            ->and($disk['serve'])->toBeFalse()
            ->and($disk['root'])->not->toStartWith(public_path())
            ->and($disk['root'])->not->toStartWith(storage_path('app/public'));
    });
});

describe('visibility', function () {
    beforeEach(function () {
        $this->company = Organization::factory()->create();
        $this->shared = Document::factory()->for($this->property)->create(['title' => 'Gedeeld']);
        $this->private = Document::factory()->for($this->property)->ownersOnly()->create(['title' => 'Privé']);
    });

    it('hides owner-only documents from residents and companies, everywhere', function (string $who) {
        if ($who === 'resident') {
            $user = User::factory()->create();
            PropertyMembership::factory()->for($this->property)->for($user)->create();
        } else {
            $user = memberOf($this->company, OrganizationRole::Manager);
            shareWith($this->property, $this->company, AccessPermission::Edit);
        }
        $privateUrl = "{$this->url}/{$this->private->id}";

        $this->actingAs($user)->get("/properties/{$this->property->id}")
            ->assertInertia(fn (Assert $page) => $page->has('documents', 1)->where('documents.0.title', 'Gedeeld'));
        $this->actingAs($user)->get($privateUrl)->assertNotFound();
        $this->actingAs($user)->get("{$privateUrl}/download")->assertNotFound();
        $this->actingAs($user)->get("{$privateUrl}/preview")->assertNotFound();
        $this->actingAs($user)->put($privateUrl, ['title' => 'x', 'document_type' => 'other', 'visibility' => 'all'])->assertNotFound();
        $this->actingAs($user)->post("{$privateUrl}/archive")->assertNotFound();

        $this->actingAs($this->owner)->get("/properties/{$this->property->id}")->assertInertia(fn (Assert $page) => $page->has('documents', 2));
        $this->actingAs($this->owner)->get("{$privateUrl}/download")->assertOk();
    })->with(['resident', 'company with edit grant']);

    it('lets a company see its own owner-only uploads, but not other companies or residents', function () {
        $manager = memberOf($this->company, OrganizationRole::Manager);
        shareWith($this->property, $this->company, AccessPermission::Edit);
        $this->actingAs($manager)->post($this->url, documentInput(['visibility' => 'owners', 'title' => 'Offerte van het bedrijf']))->assertRedirect();
        $upload = Document::query()->where('title', 'Offerte van het bedrijf')->sole();

        $otherCompany = Organization::factory()->create();
        $otherManager = memberOf($otherCompany, OrganizationRole::Manager);
        shareWith($this->property, $otherCompany, AccessPermission::Edit);
        $resident = User::factory()->create();
        PropertyMembership::factory()->for($this->property)->for($resident)->create();

        expect($upload->uploaded_by_organization_id)->toBe($this->company->id);
        $this->actingAs($manager)->get("{$this->url}/{$upload->id}/download")->assertOk();
        $this->actingAs($manager)->put("{$this->url}/{$upload->id}", ['title' => 'Offerte', 'document_type' => 'quote', 'visibility' => 'owners'])->assertRedirect();
        $this->actingAs($this->owner)->get("{$this->url}/{$upload->id}/download")->assertOk();
        $this->actingAs($otherManager)->get("{$this->url}/{$upload->id}/download")->assertNotFound();
        $this->actingAs($resident)->get("{$this->url}/{$upload->id}/download")->assertNotFound();
    });

    it('stops access to documents, also own uploads, on the next request after the grant is revoked', function () {
        $manager = memberOf($this->company, OrganizationRole::Manager);
        $grant = shareWith($this->property, $this->company, AccessPermission::Edit);
        $this->actingAs($manager)->post($this->url, documentInput(['visibility' => 'owners']));
        $own = Document::query()->where('uploaded_by_organization_id', $this->company->id)->sole();
        $this->actingAs($manager)->get("{$this->url}/{$own->id}/download")->assertOk();

        $this->actingAs($this->owner)->delete("/properties/{$this->property->id}/access-grants/{$grant->id}");

        $this->actingAs($manager)->get("{$this->url}/{$own->id}/download")->assertNotFound();
        $this->actingAs($manager)->get("{$this->url}/{$this->shared->id}/download")->assertNotFound();
        $this->actingAs($manager)->post($this->url, documentInput())->assertNotFound();
    });
});

describe('access', function () {
    beforeEach(function () {
        $this->company = Organization::factory()->create();
        $this->document = Document::factory()->for($this->property)->create();
        $this->documentUrl = "{$this->url}/{$this->document->id}";
    });

    it('lets residents and view-only companies view and download, but not change', function (string $who) {
        if ($who === 'resident') {
            $user = User::factory()->create();
            PropertyMembership::factory()->for($this->property)->for($user)->create();
        } else {
            $user = memberOf($this->company, $who === 'viewer role' ? OrganizationRole::Viewer : OrganizationRole::Manager);
            shareWith($this->property, $this->company, $who === 'viewer role' ? AccessPermission::Edit : AccessPermission::View);
        }

        $this->actingAs($user)->get($this->documentUrl)->assertOk()->assertInertia(fn (Assert $page) => $page->where('can.update', false)->where('can.purge', false));
        $this->actingAs($user)->get("{$this->documentUrl}/download")->assertOk();
        $this->actingAs($user)->get("{$this->url}/create")->assertForbidden();
        $this->actingAs($user)->post($this->url, documentInput())->assertForbidden();
        $this->actingAs($user)->put($this->documentUrl, ['title' => 'x', 'document_type' => 'other', 'visibility' => 'all'])->assertForbidden();
        $this->actingAs($user)->post("{$this->documentUrl}/archive")->assertForbidden();

        expect(Document::query()->count())->toBe(1);
    })->with(['resident', 'view grant', 'viewer role']);

    it('gives technicians, other organizations and strangers a 404 on every route', function (string $who) {
        $user = match ($who) {
            'technician' => memberOf($this->company, OrganizationRole::Technician),
            'other organization' => memberOf(Organization::factory()->create(), OrganizationRole::Owner),
            'stranger' => User::factory()->create(),
        };
        shareWith($this->property, $this->company, AccessPermission::Edit);
        $this->document->forceFill(['archived_at' => now()])->save();

        $this->actingAs($user)->get($this->documentUrl)->assertNotFound();
        $this->actingAs($user)->get("{$this->documentUrl}/download")->assertNotFound();
        $this->actingAs($user)->get("{$this->documentUrl}/preview")->assertNotFound();
        $this->actingAs($user)->get("{$this->url}/create")->assertNotFound();
        $this->actingAs($user)->post($this->url, documentInput())->assertNotFound();
        $this->actingAs($user)->post("{$this->documentUrl}/restore")->assertNotFound();
        $this->actingAs($user)->delete($this->documentUrl)->assertNotFound();

        expect(Document::query()->count())->toBe(1)
            ->and(AuditLog::query()->where('event', AuditEvent::DOCUMENT_DOWNLOADED)->count())->toBe(0);
    })->with(['technician', 'other organization', 'stranger']);

    it('needs to be logged in', function () {
        $this->get("{$this->documentUrl}/download")->assertRedirect('/login');
    });

    it('returns 404 for a document requested through another property', function () {
        [$otherProperty] = propertyWithOwner($this->owner);

        $this->actingAs($this->owner)->get("/properties/{$otherProperty->id}/documents/{$this->document->id}/download")->assertNotFound();
        $this->actingAs($this->owner)->delete("/properties/{$otherProperty->id}/documents/{$this->document->id}")->assertNotFound();
    });

    it('lets a company with an edit grant upload and archive, recorded for history, but never purge', function () {
        $manager = memberOf($this->company, OrganizationRole::Manager);
        shareWith($this->property, $this->company, AccessPermission::Edit);

        $this->actingAs($manager)->post($this->url, documentInput())->assertRedirect();
        $this->actingAs($manager)->post("{$this->documentUrl}/archive")->assertRedirect();
        $this->actingAs($manager)->delete($this->documentUrl)->assertForbidden();

        expect(Document::query()->whereNotNull('uploaded_by_organization_id')->sole()->uploaded_by_organization_id)->toBe($this->company->id)
            ->and(AuditLog::query()->where('event', AuditEvent::DOCUMENT_UPLOADED)->sole()->organization_id)->toBe($this->company->id)
            ->and($this->document->fresh()->purged_at)->toBeNull();
    });
});

describe('archiving and purging', function () {
    beforeEach(function () {
        $this->document = Document::factory()->for($this->property)->create();
        $this->documentUrl = "{$this->url}/{$this->document->id}";
    });

    it('archives and restores; an archived document is read only but still downloadable', function () {
        $this->actingAs($this->owner)->post("{$this->documentUrl}/archive")->assertRedirect($this->documentUrl);
        expect($this->document->fresh()->isArchived())->toBeTrue();

        $this->actingAs($this->owner)->put($this->documentUrl, ['title' => 'x', 'document_type' => 'other', 'visibility' => 'all'])->assertForbidden();
        $this->actingAs($this->owner)->get("{$this->documentUrl}/download")->assertOk();
        $this->actingAs($this->owner)->get($this->documentUrl)->assertInertia(fn (Assert $page) => $page->where('can.restore', true)->where('can.purge', true));

        $this->actingAs($this->owner)->post("{$this->documentUrl}/restore")->assertRedirect($this->documentUrl);
        expect($this->document->fresh()->isArchived())->toBeFalse()
            ->and(AuditLog::query()->whereIn('event', [AuditEvent::DOCUMENT_ARCHIVED, AuditEvent::DOCUMENT_RESTORED])->count())->toBe(2);
    });

    it('purges only archived documents: the file is removed, the metadata and audit stay', function () {
        $key = $this->document->storage_key;

        $this->actingAs($this->owner)->delete($this->documentUrl)->assertForbidden();
        $this->actingAs($this->owner)->post("{$this->documentUrl}/archive");
        $this->actingAs($this->owner)->delete($this->documentUrl)->assertRedirect("/properties/{$this->property->id}?tab=documents");

        $document = $this->document->fresh();
        expect(Storage::disk('documents')->exists($key))->toBeFalse()
            ->and($document->purged_at)->not->toBeNull()
            ->and($document->purged_by_user_id)->toBe($this->owner->id)
            ->and($document->checksum_sha256)->toHaveLength(64)
            ->and(AuditLog::query()->where('event', AuditEvent::DOCUMENT_PURGED)->sole()->subject_id)->toBe($document->id);

        $this->actingAs($this->owner)->get($this->documentUrl)->assertNotFound();
        $this->actingAs($this->owner)->get("{$this->documentUrl}/download")->assertNotFound();
        $this->actingAs($this->owner)->post("{$this->documentUrl}/restore")->assertNotFound();
        $this->actingAs($this->owner)->get("/properties/{$this->property->id}")->assertInertia(fn (Assert $page) => $page->has('documents', 0));
    });

    it('keeps documents downloadable but read only on an archived property', function () {
        $this->actingAs($this->owner)->post("/properties/{$this->property->id}/archive");

        $this->actingAs($this->owner)->get("{$this->documentUrl}/download")->assertOk();
        $this->actingAs($this->owner)->post($this->url, documentInput())->assertForbidden();
        $this->actingAs($this->owner)->post("{$this->documentUrl}/archive")->assertForbidden();
        $this->actingAs($this->owner)->delete($this->documentUrl)->assertForbidden();
    });
});
