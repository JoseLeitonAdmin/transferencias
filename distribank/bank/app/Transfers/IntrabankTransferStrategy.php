<?php

declare(strict_types=1);

namespace App\Transfers;

use App\Data\TransferResult;
use App\Domain\AccountCode;
use App\Domain\Exceptions\InsufficientFundsException;
use App\Domain\Exceptions\TransferRejectedException;
use App\Domain\TransferStatus;
use App\Models\Account;
use App\Models\Transfer;
use App\Services\LedgerService;
use App\Services\TransitionService;

/** RF-03: débito y crédito en una única transacción ACID con bloqueo ordenado (algoritmo A-1). */
class IntrabankTransferStrategy extends AbstractTransferStrategy
{
    public function __construct(TransitionService $transitions, private readonly LedgerService $ledger)
    {
        parent::__construct($transitions);
    }

    public function supports(AccountCode $destination): bool
    {
        return $destination->bankCode() === config('distribank.bank_code');
    }

    protected function type(): string
    {
        return Transfer::INTRABANCARIA;
    }

    protected function validate(Transfer $t): void
    {
        parent::validate($t);

        $destination = Account::query()->where('code', $t->destination_code)->first();
        if ($destination === null || ! $destination->isClient()) {
            throw new TransferRejectedException('CUENTA_DESTINO_INEXISTENTE');
        }
        if (! $destination->isActive()) {
            throw new TransferRejectedException('CUENTA_DESTINO_BLOQUEADA');
        }
    }

    protected function settle(Transfer $t): TransferResult
    {
        $destinationId = (int) Account::query()->where('code', $t->destination_code)->value('id');

        $this->ledger->atomic(function () use ($t, $destinationId) {
            $locked = $this->ledger->lockForUpdate([$t->origin_account_id, $destinationId]);
            $origin = $locked[$t->origin_account_id];
            $destination = $locked[$destinationId];

            // Estado de las cuentas ya bajo bloqueo
            if (! $origin->isActive()) {
                throw new TransferRejectedException('CUENTA_ORIGEN_INACTIVA');
            }
            if (! $destination->isActive()) {
                throw new TransferRejectedException('CUENTA_DESTINO_BLOQUEADA');
            }
            if ($origin->money()->compare($t->money()) < 0) {
                throw new InsufficientFundsException();
            }

            $this->ledger->post($t, $origin, $destination, $t->money(), $destination->code, $origin->code, 'Transferencia');
            $this->transitions->transfer($t, TransferStatus::COMPLETADA);
        });

        return new TransferResult($t->refresh());
    }
}
