<?php

declare(strict_types=1);

namespace App\Domain;

/** Estados de la orden en la cámara. Figura 15 del DDS. */
enum PaymentStatus: string
{
    case RECIBIDA = 'RECIBIDA';
    case ENTREGADA = 'ENTREGADA';
    case LIQUIDADA = 'LIQUIDADA';
    case RECHAZADA = 'RECHAZADA';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::RECIBIDA => [self::ENTREGADA, self::RECHAZADA],
            self::ENTREGADA => [self::LIQUIDADA, self::RECHAZADA],
            default => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }
}
