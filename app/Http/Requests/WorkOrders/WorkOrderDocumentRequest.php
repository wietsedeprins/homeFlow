<?php

namespace App\Http\Requests\WorkOrders;

use App\Domain\Documents\DocumentSettings;
use App\Domain\Documents\Enums\DocumentType;
use App\Domain\Documents\Enums\DocumentVisibility;
use App\Models\WorkOrder;
use App\Rules\DocumentFile;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

/**
 * A photo or document added to a work order (WO-005). Same file checks as every upload (type
 * from the content, size); images are stored as photos.
 */
class WorkOrderDocumentRequest extends FormRequest
{
    public function authorize(): Response
    {
        $workOrder = $this->route('workOrder');

        return $workOrder instanceof WorkOrder ? Gate::inspect('attachDocument', $workOrder) : Response::denyAsNotFound();
    }

    protected function prepareForValidation(): void
    {
        $title = $this->input('title');
        $title = is_string($title) && trim($title) !== '' ? trim($title) : null;
        $file = $this->file('file');

        if ($title === null && $file instanceof UploadedFile) {
            $title = mb_substr(trim(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)), 0, 255) ?: null;
        }

        $this->merge(['title' => $title]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.DocumentSettings::maxKb(), new DocumentFile],
            'title' => ['required', 'string', 'min:2', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $maxMb = DocumentSettings::maxMb();

        return [
            'file.required' => 'Kies een foto of bestand.',
            'file.max' => "Het bestand is te groot (maximaal {$maxMb} MB).",
            'file.uploaded' => "Het bestand kon niet worden opgeladen (maximaal {$maxMb} MB).",
            'title.required' => 'Geef het bestand een titel.',
        ];
    }

    public function uploadedFile(): UploadedFile
    {
        $file = $this->file('file');
        abort_unless($file instanceof UploadedFile, 422);

        return $file;
    }

    /**
     * @return array<string, mixed>
     */
    public function details(): array
    {
        $isImage = str_starts_with(DocumentFile::detectedMimeType($this->uploadedFile()), 'image/');

        return [
            'title' => $this->string('title')->toString(),
            'document_type' => ($isImage ? DocumentType::Photo : DocumentType::Other)->value,
            'document_date' => today()->toDateString(),
            'visibility' => DocumentVisibility::All->value,
        ];
    }
}
