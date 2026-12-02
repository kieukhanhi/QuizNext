<?php

namespace App\Shared\Infrastructure;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AuditWriter
{
    public function record(?int $actor, string $action, string $type, ?string $id, string $outcome = 'success', ?string $reason = null): void
    {
        $now = now('UTC');
        $correlation = request()->attributes->get('request_id');
        DB::table('audit_logs')->insert([
            'event_uuid' => (string) Str::uuid(),
            'occurred_at' => $now,
            'actor_id' => $actor,
            'actor_kind' => $actor === null ? 'service' : 'user',
            'action' => $action,
            'resource_type' => $type,
            'resource_id' => $id,
            'cycle_id' => null,
            'outcome' => $outcome,
            'reason_code' => $reason,
            'correlation_id' => is_string($correlation) ? $correlation : (string) Str::uuid(),
            'metadata' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
