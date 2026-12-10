<?php

namespace App\Support\Audit;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Writes append-only audit records (SECURITY.md §7).
 *
 * Metadata must never contain passwords, tokens, session IDs or document contents,
 * and only the personal data that the event needs.
 */
class AuditLogger
{
    public function __construct(private readonly ?Request $request = null) {}

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        string $event,
        ?User $actor = null,
        ?Organization $organization = null,
        ?Model $subject = null,
        array $metadata = [],
    ): AuditLog {
        $log = new AuditLog;
        $log->event = $event;
        $log->actor_user_id = $actor?->id;
        $log->organization_id = $organization?->id;
        $log->subject_type = $subject !== null ? class_basename($subject) : null;
        $subjectKey = $subject?->getKey();
        $log->subject_id = is_string($subjectKey) ? $subjectKey : null;
        $log->ip_address = $this->request?->ip();
        $log->metadata = $metadata === [] ? null : $metadata;
        $log->save();

        return $log;
    }
}
