<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Append-only audit record. Written exclusively through App\Support\Audit\AuditLogger.
 *
 * @property string $id
 * @property string $event
 * @property string|null $actor_user_id
 * @property string|null $organization_id
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property string|null $ip_address
 * @property array<string, mixed>|null $metadata
 * @property Carbon $created_at
 */
class AuditLog extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
