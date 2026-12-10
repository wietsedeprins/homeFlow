<?php

namespace App\Models;

use App\Domain\Documents\DocumentSettings;
use App\Domain\Documents\Enums\DocumentScanStatus;
use App\Domain\Documents\Enums\DocumentType;
use App\Domain\Documents\Enums\DocumentVisibility;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A private file of a property, optionally about one of its installations (ADR 0004, ADR 0009).
 * The file lives on a private disk under a random key; it is only served by DocumentController
 * after DocumentPolicy allowed it. Storage fields, links and uploader are set by the actions.
 *
 * @property string $id
 * @property string $property_id
 * @property string|null $asset_id
 * @property string|null $maintenance_task_id
 * @property string|null $work_order_id
 * @property string $title
 * @property DocumentType $document_type
 * @property Carbon|null $document_date
 * @property DocumentVisibility $visibility
 * @property string $disk
 * @property string $storage_key
 * @property string $original_filename
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $checksum_sha256
 * @property DocumentScanStatus $scan_status
 * @property Carbon|null $scanned_at
 * @property string|null $scan_signature
 * @property string|null $uploaded_by_user_id
 * @property string|null $uploaded_by_organization_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $archived_at
 * @property Carbon|null $purged_at
 * @property string|null $purged_by_user_id
 * @property-read Property $property
 * @property-read Asset|null $asset
 * @property-read MaintenanceTask|null $maintenanceTask
 * @property-read WorkOrder|null $workOrder
 * @property-read User|null $uploader
 * @property-read Organization|null $uploaderOrganization
 */
#[Fillable(['title', 'document_type', 'document_date', 'visibility'])]
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory, HasUuids;

    /** @var array<string, mixed> */
    protected $attributes = [
        'visibility' => 'all',
        'scan_status' => 'pending',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'visibility' => DocumentVisibility::class,
            'scan_status' => DocumentScanStatus::class,
            'scanned_at' => 'datetime',
            'document_date' => 'date',
            'size_bytes' => 'integer',
            'archived_at' => 'datetime',
            'purged_at' => 'datetime',
        ];
    }

    /** Only documents that passed the malware scan can be downloaded or previewed (ADR 0017). */
    public function isAvailable(): bool
    {
        return $this->scan_status->allowsAccess();
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function isPurged(): bool
    {
        return $this->purged_at !== null;
    }

    public function isPreviewable(): bool
    {
        return in_array($this->mime_type, DocumentSettings::previewable(), true);
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime_type, 'image/');
    }

    /**
     * Display fields for lists and the detail page (never the storage key).
     *
     * @return array<string, mixed>
     */
    public function toSummary(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'typeLabel' => $this->document_type->label(),
            'documentDate' => $this->document_date?->toDateString(),
            'visibility' => $this->visibility->value,
            'visibilityLabel' => $this->visibility->label(),
            'mimeType' => $this->mime_type,
            'sizeBytes' => $this->size_bytes,
            'isPreviewable' => $this->isPreviewable() && $this->isAvailable(),
            'isAvailable' => $this->isAvailable(),
            'scanStatus' => $this->scan_status->value,
            'scanStatusLabel' => $this->scan_status->label(),
            'isImage' => $this->isImage(),
            'isArchived' => $this->isArchived(),
            'uploadedAt' => $this->created_at->toIso8601String(),
        ];
    }

    /** @param  Builder<self>  $query */
    public function scopeNotPurged(Builder $query): void
    {
        $query->whereNull('purged_at');
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /** @return BelongsTo<MaintenanceTask, $this> */
    public function maintenanceTask(): BelongsTo
    {
        return $this->belongsTo(MaintenanceTask::class);
    }

    /** @return BelongsTo<WorkOrder, $this> */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    /** @return BelongsTo<Organization, $this> */
    public function uploaderOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'uploaded_by_organization_id');
    }
}
