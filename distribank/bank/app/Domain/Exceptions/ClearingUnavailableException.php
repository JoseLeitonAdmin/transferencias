<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

class ClearingUnavailableException extends TransferException
{
    public function __construct(string $reason = 'CAMARA_NO_DISPONIBLE', string $message = 'La cámara de compensación rechazó la conexión.')
    {
        parent::__construct($message, $reason);
    }
}
