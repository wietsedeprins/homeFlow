<?php

namespace App\Http\Controllers\Documents;

use App\Domain\Access\PropertyAccess;
use App\Domain\Documents\Actions\ArchiveDocument;
use App\Domain\Documents\Actions\PurgeDocument;
use App\Domain\Documents\Actions\UpdateDocument;
use App\Domain\Documents\Actions\UploadDocument;
use App\Domain\Documents\DocumentSettings;
use App\Domain\Documents\Enums\DocumentType;
use App\Domain\Documents\Enums\DocumentVisibility;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\DocumentRequest;
use App\Models\Asset;
use App\Models\Document;
use App\Models\Property;
use App\Models\User;
use App\Rules\DocumentFile;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Documents of a property (ADR 0004, ADR 0009). Scoped bindings: a document of another property
 * gives 404. Files are never reachable by URL on the disk: they are streamed from here, after
 * DocumentPolicy allowed it, on every request.
 */
class DocumentController extends Controller
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly AuditLogger $audit,
    ) {}

    public function create(Request $request, Property $property): Response
    {
        Gate::authorize('create', [Document::class, $property]);

        $assetId = $request->query('asset');
        $taskId = $request->query('task');
        $task = is_string($taskId) ? $property->maintenanceTasks()->with('plan')->find($taskId) : null;

        return Inertia::render('Documents/Form', [
            'property' => ['id' => $property->id, 'name' => $property->name],
            'document' => null,
            'defaultAssetId' => is_string($assetId) ? $assetId : ($task?->plan->asset_id),
            'maintenanceTask' => $task === null ? null : ['id' => $task->id, 'title' => $task->plan->title, 'dueOn' => $task->due_on->toDateString()],
            ...$this->formOptions($request, $property, null),
        ]);
    }

    public function store(DocumentRequest $request, Property $property, UploadDocument $upload): RedirectResponse
    {
        $document = $upload->upload($this->user($request), $property, $request->uploadedFile(), $request->details(), $request->assetId(), $request->maintenanceTaskId());

        return redirect()->route('properties.documents.show', [$property, $document])->with('success', 'Het document is opgeladen.');
    }

    public function show(Request $request, Property $property, Document $document): Response
    {
        Gate::authorize('view', $document);

        $user = $this->user($request);
        $document->load(['asset', 'uploaderOrganization', 'maintenanceTask.plan']);
        $asset = $document->asset;

        return Inertia::render('Documents/Show', [
            'property' => ['id' => $property->id, 'name' => $property->name, 'isArchived' => $property->isArchived()],
            'document' => [
                ...$document->toSummary(),
                'originalFilename' => $document->original_filename,
                'uploadedBy' => $document->uploaderOrganization !== null ? $document->uploaderOrganization->name : 'Eigenaar',
                'asset' => $asset === null ? null : ['id' => $asset->id, 'name' => $asset->name, 'isArchived' => $asset->isArchived()],
                'maintenanceTask' => $document->maintenanceTask === null ? null : [
                    'id' => $document->maintenanceTask->id,
                    'title' => $document->maintenanceTask->plan->title,
                ],
                'archivedAt' => $document->archived_at?->toIso8601String(),
            ],
            'can' => [
                'update' => Gate::forUser($user)->allows('update', $document),
                'archive' => Gate::forUser($user)->allows('archive', $document),
                'restore' => Gate::forUser($user)->allows('restore', $document),
                'purge' => Gate::forUser($user)->allows('purge', $document),
            ],
        ]);
    }

    public function edit(Request $request, Property $property, Document $document): Response
    {
        Gate::authorize('update', $document);

        return Inertia::render('Documents/Form', [
            'property' => ['id' => $property->id, 'name' => $property->name],
            'document' => [
                'id' => $document->id,
                'title' => $document->title,
                'document_type' => $document->document_type->value,
                'document_date' => $document->document_date?->toDateString() ?? '',
                'visibility' => $document->visibility->value,
                'asset_id' => $document->asset_id ?? '',
            ],
            'defaultAssetId' => null,
            'maintenanceTask' => null,
            ...$this->formOptions($request, $property, $document),
        ]);
    }

    public function update(DocumentRequest $request, Property $property, Document $document, UpdateDocument $update): RedirectResponse
    {
        $update->update($this->user($request), $document, $request->details(), $request->assetId());

        return redirect()->route('properties.documents.show', [$property, $document])->with('success', 'Het document is bijgewerkt.');
    }

    public function download(Request $request, Property $property, Document $document): StreamedResponse
    {
        Gate::authorize('download', $document);

        $this->logDownload($request, $document, false);

        return Storage::disk($document->disk)->download($document->storage_key, $document->original_filename, $this->fileHeaders($document));
    }

    /**
     * Shown in the browser, only for PDF and common images (not HEIC). The type was checked on
     * the content at upload, and nosniff stops the browser from guessing another one.
     */
    public function preview(Request $request, Property $property, Document $document): StreamedResponse
    {
        Gate::authorize('download', $document);
        abort_unless($document->isPreviewable(), 404);

        $this->logDownload($request, $document, true);

        $headers = $this->fileHeaders($document);

        // Images may not run anything. PDFs are left to the browser's own sandboxed viewer, which
        // a "sandbox" policy would block.
        if ($document->isImage()) {
            $headers['Content-Security-Policy'] = "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox";
        }

        return Storage::disk($document->disk)->response($document->storage_key, $document->original_filename, $headers, 'inline');
    }

    public function archive(Request $request, Property $property, Document $document, ArchiveDocument $archive): RedirectResponse
    {
        Gate::authorize('archive', $document);

        $archive->archive($this->user($request), $document);

        return redirect()->route('properties.documents.show', [$property, $document])->with('success', 'Het document is gearchiveerd.');
    }

    public function restore(Request $request, Property $property, Document $document, ArchiveDocument $archive): RedirectResponse
    {
        Gate::authorize('restore', $document);

        $archive->restore($this->user($request), $document);

        return redirect()->route('properties.documents.show', [$property, $document])->with('success', 'Het document is hersteld.');
    }

    public function purge(Request $request, Property $property, Document $document, PurgeDocument $purge): RedirectResponse
    {
        Gate::authorize('purge', $document);

        $purge->purge($this->user($request), $document);

        return redirect()->route('properties.show', [$property, 'tab' => 'documents'])->with('success', 'Het document is definitief verwijderd.');
    }

    /**
     * @return array<string, string>
     */
    private function fileHeaders(Document $document): array
    {
        return [
            'Content-Type' => $document->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];
    }

    private function logDownload(Request $request, Document $document, bool $inline): void
    {
        $user = $this->user($request);

        $this->audit->record(AuditEvent::DOCUMENT_DOWNLOADED, $user, $this->access->actingOrganization($user, $document->property), $document, [
            'property_id' => $document->property_id,
            'inline' => $inline,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(Request $request, Property $property, ?Document $document): array
    {
        $assets = $property->assets()
            ->where(fn ($query) => $query->whereNull('archived_at')->when($document?->asset_id !== null, fn ($q) => $q->orWhere('id', $document?->asset_id)))
            ->orderBy('name')
            ->get();

        $user = $this->user($request);

        return [
            'typeOptions' => DocumentType::options(),
            'visibilityOptions' => DocumentVisibility::options(),
            'assetOptions' => array_values($assets->map(fn (Asset $asset) => ['value' => $asset->id, 'label' => $asset->name])->all()),
            'accept' => DocumentFile::acceptAttribute(),
            'allowedTypes' => DocumentFile::allowedList(),
            'maxMb' => DocumentSettings::maxMb(),
            'isOwner' => $this->access->isOwner($user, $property),
        ];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
