<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use RuntimeException;

/** Regla de validación incumplida; se responde RJCT con el código ISO. */
class PaymentRejectedException extends RuntimeException
{
    public function __construct(public readonly string $reasonCode, string $message = '')
    {
        parent::__construct($message !== '' ? $message : $reasonCode);
    }
}
