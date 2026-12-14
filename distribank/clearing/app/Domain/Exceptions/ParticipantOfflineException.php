<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use RuntimeException;

/** Fallo de transporte hacia el banco beneficiario; motivo ISO AB08. */
class ParticipantOfflineException extends RuntimeException
{
    public const REASON = 'AB08';
}
