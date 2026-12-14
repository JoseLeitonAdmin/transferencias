<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

class InsufficientFundsException extends TransferException
{
    public function __construct(string $reason = 'FONDOS_INSUFICIENTES', string $message = 'Saldo insuficiente.')
    {
        parent::__construct($message, $reason);
    }
}
