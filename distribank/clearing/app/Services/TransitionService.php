<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Exceptions\InvalidTransitionException;
use App\Domain\PaymentStatus;
use App\Models\Payment;

/** State (variante con enum) para las órdenes: valida, persiste y audita cada transición. */
class TransitionService
{
    public function __construct(private readonly AuditService $audit)
    {
    }

    /** @param array<string,mixed> $detail */
    public function payment(Payment $p, PaymentStatus $to, ?string $reason = null, array $detail = []): void
    {
        $from = $p->status;
        if (! $from->canTransitionTo($to)) {
            throw new InvalidTransitionException("{$from->value} → {$to->value}");
        }
        $p->status = $to;
        $p->reason_code = $reason ?? $p->reason_code;
        $p->save();

        $this->audit->record('PAYMENT', (string) $p->id, 'PAYMENT_'.$to->value, $from->value, $to->value, $reason, $detail + ['end_to_end_id' => $p->end_to_end_id], $p->correlation_id);
    }
}
