<?php

declare(strict_types=1);

namespace App\Transfers;

use App\Domain\AccountCode;
use App\Domain\Exceptions\TransferRejectedException;

/** Simple Factory: elige la estrategia por código de entidad destino (RN-04, RF-04.1). */
class TransferStrategyFactory
{
    /** @param iterable<TransferStrategy> $strategies */
    public function __construct(private readonly iterable $strategies)
    {
    }

    public function for(AccountCode $destination): TransferStrategy
    {
        foreach ($this->strategies as $strategy) {
            if ($strategy->supports($destination)) {
                return $strategy;
            }
        }

        throw new TransferRejectedException('BANCO_DESTINO_DESCONOCIDO');
    }
}
