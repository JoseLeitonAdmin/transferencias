<?php

declare(strict_types=1);

namespace App\Domain;

/** Estados del crédito entrante en el banco beneficiario. Figura 15 del DDS. */
enum InboundStatus: string
{
    case PENDIENTE = 'PENDIENTE';
    case ACREDITADA = 'ACREDITADA';
    case ANULADA = 'ANULADA';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PENDIENTE => [self::ACREDITADA, self::ANULADA],
            default => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }
}
