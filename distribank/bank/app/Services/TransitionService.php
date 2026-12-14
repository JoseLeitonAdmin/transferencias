<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Exceptions\InvalidTransitionException;
use App\Domain\InboundStatus;
use App\Domain\TransferStatus;
use App\Models\InboundTransfer;
use App\Models\Transfer;
use Illuminate\Support\Facades\DB;

/**
 * State (variante con enum): única vía para cambiar el estado de una transferencia o crédito.
 * Valida la transición, la persiste, la audita y programa la difusión tras el commit (RF-08.3).
 */
class TransitionService
{
    public function __construct(private readonly AuditService $audit, private readonly RealtimeNotifier $notifier)
    {
    }

    /** @param array<string,mixed> $detail */
    public function transfer(Transfer $t, TransferStatus $to, ?string $reason = null, array $detail = []): void
    {
        $from = $t->status;
        if (! $from->canTransitionTo($to)) {
            throw new InvalidTransitionException('TRANSICION_INVALIDA', "{$from->value} → {$to->value}");
        }

        $t->status = $to;
        $t->reason = $reason ?? $t->reason;
        $t->save();

        $this->audit->record('TRANSFER', (string) $t->id, 'TRANSFER_'.$to->value, $from->value, $to->value, $reason, $detail, $t->correlation_id);
        DB::afterCommit(fn () => $this->notifier->transferChanged($t));
    }

    /** @param array<string,mixed> $detail */
    public function inbound(InboundTransfer $i, InboundStatus $to, ?string $reason = null, array $detail = []): void
    {
        $from = $i->status;
        if (! $from->canTransitionTo($to)) {
            throw new InvalidTransitionException('TRANSICION_INVALIDA', "{$from->value} → {$to->value}");
        }

        $i->status = $to;
        $i->reason = $reason ?? $i->reason;
        $i->save();

        $this->audit->record('INBOUND', (string) $i->id, 'INBOUND_'.$to->value, $from->value, $to->value, $reason, $detail, $i->correlation_id);
        DB::afterCommit(fn () => $this->notifier->inboundChanged($i));
    }
}
