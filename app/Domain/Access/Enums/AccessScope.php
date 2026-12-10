<?php

namespace App\Domain\Access\Enums;

/**
 * What a grant covers. Only the whole property for now; specific assets and documents
 * follow when those modules exist (Sprint 4 and 5).
 */
enum AccessScope: string
{
    case Property = 'property';
}
