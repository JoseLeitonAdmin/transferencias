<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

class ClearingTimeoutException extends TransferException
{
    public function __construct(string $reason = 'CAMARA_SIN_RESPUESTA', string $message = 'La cámara no respondió a tiempo.')
    {
        parent::__construct($message, $reason);
    }
}
