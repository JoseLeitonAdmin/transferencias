<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

class InvalidAmountException extends TransferException
{
    public function __construct(string $reason = 'MONTO_INVALIDO', string $message = 'Monto inválido.')
    {
        parent::__construct($message, $reason);
    }
}
