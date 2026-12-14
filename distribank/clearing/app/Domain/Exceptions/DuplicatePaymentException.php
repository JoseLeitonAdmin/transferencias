<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use App\Models\Payment;
use RuntimeException;

/** Mismo mensaje con el mismo contenido: no es un rechazo, se devuelve el pacs.002 ya emitido (RF-06.8). */
class DuplicatePaymentException extends RuntimeException
{
    public function __construct(public readonly Payment $payment)
    {
        parent::__construct('Orden repetida');
    }
}
