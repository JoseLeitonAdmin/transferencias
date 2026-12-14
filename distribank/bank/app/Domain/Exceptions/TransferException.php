<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use RuntimeException;

/** Raíz de las excepciones de negocio de transferencias. */
class TransferException extends RuntimeException
{
    public function __construct(string $message = '', public readonly string $reason = 'ERROR')
    {
        parent::__construct($message !== '' ? $message : $reason);
    }
}
