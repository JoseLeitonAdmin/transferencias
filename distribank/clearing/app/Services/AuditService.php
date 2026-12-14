<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditEvent;
use Illuminate\Support\Facades\Log;

/** Registra cada transición en audit_events (solo inserción) y en el canal de registros "audit". */
class AuditService
{
    public function __construct(private readonly CorrelationContext $correlation)
    {
    }

    /** @param array<string,mixed> $detail */
    public function record(
        string $referenceType,
        string $referenceId,
        string $event,
        ?string $from,
        ?string $to,
        ?string $reason = null,
        array $detail = [],
        ?string $correlationId = null,
    ): AuditEvent {
        $correlationId ??= $this->correlation->id();

        $row = AuditEvent::create([
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'correlation_id' => $correlationId,
            'node' => config('distribank.bank_code'),
            'event' => $event,
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason,
            'detail' => $detail === [] ? null : $detail,
        ]);

        Log::channel('audit')->info($event, [
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'from' => $from,
            'to' => $to,
            'reason' => $reason,
            'correlation_id' => $correlationId,
        ]);

        return $row;
    }
}
