<?php

namespace App\Http\Requests\Documents;

use App\Domain\Documents\DocumentSettings;
use App\Domain\Documents\Enums\DocumentType;
use App\Domain\Documents\Enums\DocumentVisibility;
use App\Models\Document;
use App\Models\Property;
use App\Rules\DocumentFile;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Upload a document (with file) or change its details (without). Authorized before validation.
 */
class DocumentRequest extends FormRequest
{
    public function authorize(): Response
    {
        $document = $this->route('document');

        if ($document instanceof Document) {
            return Gate::inspect('update', $document);
        }

        $property = $this->route('property');

        return $property instanceof Property
            ? Gate::inspect('create', [Document::class, $property])
            : Response::denyAsNotFound();
    }

    protected function prepareForValidation(): void
    {
        $clean = [];

        foreach (['title', 'document_date', 'asset_id', 'maintenance_task_id'] as $field) {
            $value = $this->input($field);
            $clean[$field] = is_string($value) && trim($value) !== '' ? trim($value) : null;
        }

        // Without a title, the file name (without extension) is used.
        $file = $this->file('file');
        if ($clean['title'] === null && $file instanceof UploadedFile && ! $this->route('document') instanceof Document) {
            $clean['title'] = mb_substr(trim(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)), 0, 255) ?: null;
        }

        $clean['document_type'] = $this->filled('document_type') ? $this->input('document_type') : DocumentType::Other->value;
        $clean['visibility'] = $this->filled('visibility') ? $this->input('visibility') : DocumentVisibility::All->value;

        $this->merge($clean);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $creating = ! $this->route('document') instanceof Document;

        return [
            ...($creating ? ['file' => ['required', 'file', 'max:'.DocumentSettings::maxKb(), new DocumentFile]] : []),
            'title' => ['required', 'string', 'min:2', 'max:255'],
            'document_type' => ['required', Rule::enum(DocumentType::class)],
            'document_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'visibility' => ['required', Rule::enum(DocumentVisibility::class)],
            'asset_id' => ['nullable', 'uuid', Rule::exists('assets', 'id')->where(fn (Builder $query) => $this->linkableAssets($query))],
            'maintenance_task_id' => ['nullable', 'uuid', Rule::exists('maintenance_tasks', 'id')->where('property_id', $this->propertyId())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $maxMb = DocumentSettings::maxMb();

        return [
            'file.required' => 'Kies een bestand.',
            'file.max' => "Het bestand is te groot (maximaal {$maxMb} MB).",
            'file.uploaded' => "Het bestand kon niet worden opgeladen (maximaal {$maxMb} MB).",
            'title.required' => 'Geef het document een titel.',
            'document_date.before_or_equal' => 'De datum kan niet in de toekomst liggen.',
            'asset_id.exists' => 'Kies een installatie van deze woning.',
            'maintenance_task_id.exists' => 'Deze onderhoudstaak hoort niet bij deze woning.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return [
            'title' => $this->string('title')->toString(),
            'document_type' => $this->string('document_type')->toString(),
            'document_date' => $this->filled('document_date') ? $this->string('document_date')->toString() : null,
            'visibility' => $this->string('visibility')->toString(),
        ];
    }

    public function assetId(): ?string
    {
        return $this->filled('asset_id') ? $this->string('asset_id')->toString() : null;
    }

    public function maintenanceTaskId(): ?string
    {
        return $this->filled('maintenance_task_id') ? $this->string('maintenance_task_id')->toString() : null;
    }

    private function propertyId(): ?string
    {
        $property = $this->route('property');

        return $property instanceof Property ? $property->id : null;
    }

    public function uploadedFile(): UploadedFile
    {
        $file = $this->file('file');
        abort_unless($file instanceof UploadedFile, 422);

        return $file;
    }

    /**
     * Installations of this property that are not archived; an existing link to an installation
     * that was archived later may stay.
     */
    private function linkableAssets(Builder $query): void
    {
        $property = $this->route('property');
        $document = $this->route('document');
        $current = $document instanceof Document ? $document->asset_id : null;

        $query->where('property_id', $property instanceof Property ? $property->id : null)
            ->where(fn (Builder $q) => $q->whereNull('archived_at')->when($current !== null, fn (Builder $c) => $c->orWhere('id', $current)));
    }
}
