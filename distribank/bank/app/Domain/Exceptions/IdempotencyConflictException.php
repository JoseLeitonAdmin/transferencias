<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

class IdempotencyConflictException extends TransferException
{
    public function __construct(string $reason = 'IDEMPOTENCY_CONFLICT', string $message = 'La clave de idempotencia ya se usó con otro contenido.')
    {
        parent::__construct($message, $reason);
    }
}
