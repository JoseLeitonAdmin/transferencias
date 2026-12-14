<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

class InvalidTransitionException extends TransferException
{
    public function __construct(string $reason = 'TRANSICION_INVALIDA', string $message = 'Transición de estado no permitida.')
    {
        parent::__construct($message, $reason);
    }
}
