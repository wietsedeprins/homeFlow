<?php

namespace App\Support;

final class Search
{
    /** A case-insensitive "contains" pattern for LIKE on lower(column), with wildcards escaped. */
    public static function containsPattern(string $term): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower(trim($term))).'%';
    }
}
