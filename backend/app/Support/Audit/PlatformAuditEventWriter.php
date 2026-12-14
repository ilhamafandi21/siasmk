<?php

namespace App\Support\Audit;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PlatformAuditEventWriter
{
    public function record(
        string $eventKey,
        ?int $actorUserId = null,
        ?int $tenantId = null,
        ?string $subjectType = null,
        ?string $subjectId = null,
        array $metadata = [],
        ?Request $request = null,
    ): void {
        DB::connection('pgsql')->table('platform_audit_events')->insert([
            'actor_user_id' => $actorUserId,
            'tenant_id' => $tenantId,
            'event_key' => $eventKey,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
            'request_id' => $request?->headers->get('X-Request-ID'),
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'created_at' => now(),
        ]);
    }
}
