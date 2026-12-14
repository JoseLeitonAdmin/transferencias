<?php

declare(strict_types=1);

namespace App\Domain;

/** Estados de la transferencia saliente (State, variante con enum). Figura 14 del DDS. */
enum TransferStatus: string
{
    case PENDIENTE = 'PENDIENTE';
    case RETENIDA = 'RETENIDA';
    case EN_VERIFICACION = 'EN_VERIFICACION';
    case COMPLETADA = 'COMPLETADA';
    case REVERTIDA = 'REVERTIDA';
    case RECHAZADA = 'RECHAZADA';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PENDIENTE => [self::RECHAZADA, self::COMPLETADA, self::RETENIDA],
            self::RETENIDA => [self::COMPLETADA, self::REVERTIDA, self::EN_VERIFICACION],
            self::EN_VERIFICACION => [self::COMPLETADA, self::REVERTIDA],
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

    /** Estados en los que el dinero sigue retenido a la espera de la cámara. */
    public function isIntermediate(): bool
    {
        return $this === self::RETENIDA || $this === self::EN_VERIFICACION;
    }
}
