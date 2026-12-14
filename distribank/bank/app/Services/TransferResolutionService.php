<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\TransferStatus;
use App\Models\IsoMessage;
use App\Models\Transfer;
use DistriBank\Iso20022\Dto\PaymentStatusReport;
use Illuminate\Support\Facades\Log;

/**
 * Aplica a una transferencia retenida el resultado de la cámara (RF-04.3 a 04.5). Todas las operaciones
 * son idempotentes: bajo el bloqueo de la fila, si ya no está en un estado intermedio no hacen nada.
 */
class TransferResolutionService
{
    public function __construct(private readonly LedgerService $ledger, private readonly TransitionService $transitions)
    {
    }

    public function applyReport(Transfer $t, PaymentStatusReport $report): void
    {
        $status = $report->status;
        if ($status->isSettled()) {
            $this->complete($t);
        } elseif ($status->isRejected()) {
            $this->revert($t, (string) $status->reason);
        } else {
            $this->markVerifying($t);   // PDNG o ACCP: la cámara aún no liquidó
        }
    }

    public function complete(Transfer $t): void
    {
        $this->ledger->atomic(function () use ($t) {
            $fresh = $this->lockIntermediate($t);
            if ($fresh !== null) {
                $this->transitions->transfer($fresh, TransferStatus::COMPLETADA, null, ['via' => 'pacs.002 ACSC']);
            }
        });
        $t->refresh();
    }

    /** Restituye el monto en una transacción ACID: débito a compensación, crédito al cliente. */
    public function revert(Transfer $t, string $reason): void
    {
        $this->ledger->atomic(function () use ($t, $reason) {
            $fresh = $this->lockIntermediate($t);
            if ($fresh === null) {
                return;
            }
            $compensation = $this->ledger->compensationAccount();
            $locked = $this->ledger->lockForUpdate([$fresh->origin_account_id, $compensation->id]);

            $this->ledger->post(
                $fresh,
                $locked[$compensation->id],
                $locked[$fresh->origin_account_id],
                $fresh->money(),
                $fresh->destination_code,
                $fresh->destination_code,
                'Reverso '.$reason,
            );
            IsoMessage::query()->where('transfer_id', $fresh->id)->where('direction', 'OUT')
                ->where('status', IsoMessage::PENDIENTE)->update(['status' => IsoMessage::CANCELADO]);
            $this->transitions->transfer($fresh, TransferStatus::REVERTIDA, $reason);
        });
        $t->refresh();
    }

    public function markVerifying(Transfer $t): void
    {
        $this->ledger->atomic(function () use ($t) {
            $fresh = $this->lockIntermediate($t);
            if ($fresh !== null && $fresh->status === TransferStatus::RETENIDA) {
                $this->transitions->transfer($fresh, TransferStatus::EN_VERIFICACION, 'SIN_RESPUESTA_CAMARA');
            }
        });
        $t->refresh();
    }

    /** Relee la transferencia con bloqueo; null si ya salió de RETENIDA/EN_VERIFICACION. */
    private function lockIntermediate(Transfer $t): ?Transfer
    {
        $fresh = Transfer::query()->whereKey($t->id)->lockForUpdate()->first();
        if ($fresh === null || ! $fresh->status->isIntermediate()) {
            Log::info('Resolución ignorada: la transferencia ya no está en estado intermedio', ['transfer' => $t->id]);

            return null;
        }

        return $fresh;
    }
}
