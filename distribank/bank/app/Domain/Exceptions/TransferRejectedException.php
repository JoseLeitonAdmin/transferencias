<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

class TransferRejectedException extends TransferException
{
    public function __construct(string $reason = 'RECHAZADA', string $message = 'Transferencia rechazada.')
    {
        parent::__construct($message, $reason);
    }
}
