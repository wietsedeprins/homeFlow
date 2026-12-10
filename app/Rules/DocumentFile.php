<?php

namespace App\Rules;

use App\Domain\Documents\DocumentSettings;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * An allowed document (config homeflow.documents): the extension must be on the list and the
 * real content (finfo, not the browser's Content-Type) must match that extension. A program or
 * web page renamed to .pdf is rejected. The size limit is a separate "max" rule.
 */
class DocumentFile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail('Het bestand kon niet worden opgeladen.');

            return;
        }

        $types = self::types();
        $extension = strtolower($value->getClientOriginalExtension());

        if (! array_key_exists($extension, $types)) {
            $fail('Alleen '.self::allowedList().' zijn toegestaan.');

            return;
        }

        if (! in_array(self::detectedMimeType($value), $types[$extension], true)) {
            $fail('De inhoud van het bestand past niet bij de extensie .'.$extension.'.');
        }
    }

    /** The MIME type read from the content itself. */
    public static function detectedMimeType(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        $detected = $path === false ? false : (new \finfo(FILEINFO_MIME_TYPE))->file($path);

        return is_string($detected) ? $detected : 'application/octet-stream';
    }

    /** @return array<string, list<string>> */
    public static function types(): array
    {
        return DocumentSettings::types();
    }

    public static function allowedList(): string
    {
        return implode(', ', array_map(fn (string $extension) => strtoupper($extension), array_keys(self::types())));
    }

    /** For the browser's file picker (a hint only; the server decides). */
    public static function acceptAttribute(): string
    {
        return implode(',', array_map(fn (string $extension) => '.'.$extension, array_keys(self::types())));
    }
}
