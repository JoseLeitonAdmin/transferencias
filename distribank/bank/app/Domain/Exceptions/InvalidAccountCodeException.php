<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

class InvalidAccountCodeException extends TransferException
{
    public function __construct(string $reason = 'CUENTA_DESTINO_INVALIDA', string $message = 'Código de cuenta inválido.')
    {
        parent::__construct($message, $reason);
    }
}
