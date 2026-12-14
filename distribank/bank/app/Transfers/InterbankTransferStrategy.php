<?php

declare(strict_types=1);

namespace App\Transfers;

use App\Clearing\ClearingHouseConnector;
use App\Data\TransferResult;
use App\Domain\AccountCode;
use App\Domain\Exceptions\ClearingTimeoutException;
use App\Domain\Exceptions\ClearingUnavailableException;
use App\Domain\Exceptions\InsufficientFundsException;
use App\Domain\Exceptions\TransferRejectedException;
use App\Domain\TransferStatus;
use App\Models\IsoMessage;
use App\Models\Transfer;
use App\Services\LedgerService;
use App\Services\TransferResolutionService;
use App\Services\TransitionService;

/**
 * RF-04: retiene el monto (ACID), envía el pacs.008 a la cámara y aplica el pacs.002.
 * Ninguna llamada HTTP ocurre con una transacción abierta (restricción 5).
 */
class InterbankTransferStrategy extends AbstractTransferStrategy
{
    public function __construct(
        TransitionService $transitions,
        private readonly LedgerService $ledger,
        private readonly ClearingHouseConnector $connector,
        private readonly TransferResolutionService $resolution,
    ) {
        parent::__construct($transitions);
    }

    public function supports(AccountCode $destination): bool
    {
        return $destination->bankCode() !== config('distribank.bank_code')
            && in_array($destination->bankCode(), config('distribank.participants'), true);
    }

    protected function type(): string
    {
        return Transfer::INTERBANCARIA;
    }

    protected function settle(Transfer $t): TransferResult
    {
        // Fase 1 (ACID): débito al cliente, crédito a compensación, RETENIDA y pacs.008 en la bandeja
        /** @var IsoMessage $message */
        $message = $this->ledger->atomic(function () use ($t) {
            $compensation = $this->ledger->compensationAccount();
            $locked = $this->ledger->lockForUpdate([$t->origin_account_id, $compensation->id]);
            $origin = $locked[$t->origin_account_id];
            $compensation = $locked[$compensation->id];

            if (! $origin->isActive()) {
                throw new TransferRejectedException('CUENTA_ORIGEN_INACTIVA');
            }
            if ($origin->money()->compare($t->money()) < 0) {
                throw new InsufficientFundsException();
            }

            $this->ledger->post($t, $origin, $compensation, $t->money(), $t->destination_code, $t->destination_code, 'Transferencia interbancaria');
            $message = $this->connector->enqueue($t, $origin->user->name, $origin->code);
            $this->transitions->transfer($t, TransferStatus::RETENIDA, null, ['end_to_end_id' => $t->end_to_end_id, 'uetr' => $t->uetr]);

            return $message;
        });

        // Fase 2 (sin transacción): envío a la cámara y aplicación del resultado
        try {
            $report = $this->connector->send($message);
            $this->resolution->applyReport($t, $report);
        } catch (ClearingUnavailableException $e) {
            $this->resolution->revert($t, $e->reason);          // RF-04.4: conexión rechazada
        } catch (ClearingTimeoutException) {
            $this->resolution->markVerifying($t);               // RF-04.5: sin respuesta en 3 s
        }

        return new TransferResult($t->refresh());
    }
}
