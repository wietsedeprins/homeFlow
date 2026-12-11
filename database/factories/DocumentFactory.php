<?php

namespace Database\Factories;

use App\Domain\Documents\DocumentSettings;
use App\Models\Document;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;

/**
 * Writes a small fictitious PDF to the documents disk (use Storage::fake('documents') in tests).
 *
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'title' => 'Document '.fake()->unique()->numberBetween(1, 99999),
            'document_type' => 'other',
            'visibility' => 'all',
            'disk' => DocumentSettings::disk(),
            'storage_key' => fn () => 'test/'.bin2hex(random_bytes(20)),
            'original_filename' => 'document.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 0,
            'checksum_sha256' => str_repeat('0', 64),
            // Most tests are about access, not scanning: factory documents are already scanned.
            'scan_status' => 'clean',
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Document $document) {
            if ($document->purged_at !== null) {
                return;
            }

            $content = $document->mime_type === 'image/png' ? self::png() : self::pdf();
            Storage::disk($document->disk)->put($document->storage_key, $content);
            $document->size_bytes = strlen($content);
            $document->checksum_sha256 = hash('sha256', $content);
        });
    }

    public function ownersOnly(): static
    {
        return $this->state(fn () => ['visibility' => 'owners']);
    }

    public function archived(): static
    {
        return $this->state(fn () => ['archived_at' => now()]);
    }

    public function photo(): static
    {
        return $this->state(fn () => ['document_type' => 'photo', 'mime_type' => 'image/png', 'original_filename' => 'foto.png']);
    }

    /** A plain 96x64 teal PNG (no GD needed), so previews show something. */
    public static function png(): string
    {
        [$width, $height] = [96, 64];
        $row = "\x00".str_repeat("\x0F\x76\x6E", $width);
        $chunk = fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1A\n"
            .$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
            .$chunk('IDAT', (string) gzcompress(str_repeat($row, $height)))
            .$chunk('IEND', '');
    }

    /** A minimal valid PDF with fictitious content. */
    public static function pdf(): string
    {
        return "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
            ."3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    }
}
