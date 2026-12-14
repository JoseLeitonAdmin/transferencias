<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

class PaymentNotFoundException extends TransferException
{
    public function __construct(string $reason = 'ORDEN_NO_ENCONTRADA', string $message = 'La cámara no conoce la orden.')
    {
        parent::__construct($message, $reason);
    }
}
