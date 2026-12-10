<?php

namespace App\Domain\Documents;

use Illuminate\Support\Facades\Config;

/** Typed access to config/homeflow.php "documents" (limits are configuration, not code). */
final class DocumentSettings
{
    public static function disk(): string
    {
        return Config::string('homeflow.documents.disk');
    }

    public static function maxKb(): int
    {
        return Config::integer('homeflow.documents.max_kb');
    }

    public static function maxMb(): int
    {
        return (int) round(self::maxKb() / 1024);
    }

    /**
     * Allowed extensions with the MIME types their content may have.
     *
     * @return array<string, list<string>>
     */
    public static function types(): array
    {
        $types = [];

        foreach (Config::array('homeflow.documents.types') as $extension => $mimeTypes) {
            $types[(string) $extension] = array_values(array_filter((array) $mimeTypes, is_string(...)));
        }

        return $types;
    }

    /** @return list<string> */
    public static function previewable(): array
    {
        return array_values(array_filter(Config::array('homeflow.documents.previewable'), is_string(...)));
    }
}
