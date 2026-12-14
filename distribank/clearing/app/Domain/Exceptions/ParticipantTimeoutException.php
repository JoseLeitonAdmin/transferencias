<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use RuntimeException;

/** Fallo de transporte hacia el banco beneficiario; motivo ISO AB05. */
class ParticipantTimeoutException extends RuntimeException
{
    public const REASON = 'AB05';
}
