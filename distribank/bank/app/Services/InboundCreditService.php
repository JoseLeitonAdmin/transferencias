<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\AccountCode;
use App\Domain\InboundStatus;
use App\Domain\Money;
use App\Models\Account;
use App\Models\InboundTransfer;
use DistriBank\Iso20022\Dto\CreditTransfer;
use DistriBank\Iso20022\Dto\IsoStatus;
use DistriBank\Iso20022\Dto\PaymentStatusReport;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;

/** Créditos entrantes de la cámara (RF-04.6, RF-04.7): idempotentes por UETR (RF-04.8). */
class InboundCreditService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly TransitionService $transitions,
        private readonly AuditService $audit,
        private readonly CorrelationContext $correlation,
    ) {
    }

    /**
     * Valida el pacs.008 (cuenta existente y activa, moneda USD), registra el crédito PENDIENTE y responde ACCP;
     * en caso contrario RJCT con AC01, AC06, AM02, AM03 o RC01.
     *
     * @return array{0: IsoStatus, 1: ?InboundTransfer}
     */
    public function receive(CreditTransfer $ct): array
    {
        // Receptor idempotente: misma respuesta ante un UETR ya recibido
        if ($existing = InboundTransfer::query()->where('uetr', $ct->uetr)->first()) {
            return [$this->statusOf($existing), $existing];
        }

        $rejection = $this->validate($ct);
        if ($rejection !== null) {
            Log::channel('iso')->warning('pacs.008 rechazado', ['reason' => $rejection, 'end_to_end_id' => $ct->endToEndId]);

            return [IsoStatus::rejected($rejection), null];
        }

        $account = Account::query()->where('code', strtoupper($ct->creditorAccount))->firstOrFail();

        try {
            $inbound = InboundTransfer::create([
                'destination_account_id' => $account->id,
                'end_to_end_id' => $ct->endToEndId,
                'uetr' => $ct->uetr,
                'origin_bank' => $ct->debtorAgent,
                'origin_account' => $ct->debtorAccount,
                'origin_name' => mb_substr(trim($ct->debtorName), 0, 140),
                'description' => $ct->remittance !== null ? mb_substr(trim($ct->remittance), 0, 140) : null,
                'msg_id' => $ct->msgId,
                'amount' => Money::parse($ct->amount)->amount,
                'status' => InboundStatus::PENDIENTE,
                'correlation_id' => $this->correlation->id(),
            ]);
        } catch (UniqueConstraintViolationException) {
            $existing = InboundTransfer::query()->where('uetr', $ct->uetr)->firstOrFail();

            return [$this->statusOf($existing), $existing];
        }

        $this->audit->record('INBOUND', (string) $inbound->id, 'INBOUND_PENDIENTE', null, 'PENDIENTE', null, [
            'end_to_end_id' => $ct->endToEndId, 'origin_bank' => $ct->debtorAgent,
        ], $inbound->correlation_id);

        return [IsoStatus::accepted(), $inbound];
    }

    /** RF-04.7: ACSC acredita (ACID) y marca ACREDITADA; RJCT marca ANULADA sin asientos. Idempotente. */
    public function settle(PaymentStatusReport $report): void
    {
        $inbound = InboundTransfer::query()->where('uetr', $report->uetr)->first();
        if ($inbound === null) {
            Log::channel('iso')->warning('pacs.002 de un crédito desconocido', ['uetr' => $report->uetr]);

            return;
        }
        $this->correlation->set($inbound->correlation_id);

        if ($report->status->isRejected()) {
            $this->ledger->atomic(function () use ($inbound, $report) {
                $locked = InboundTransfer::query()->whereKey($inbound->id)->lockForUpdate()->first();
                if ($locked->status === InboundStatus::PENDIENTE) {
                    $this->transitions->inbound($locked, InboundStatus::ANULADA, $report->status->reason);
                }
            });

            return;
        }
        if (! $report->status->isSettled()) {
            return;     // ACCP o PDNG no acreditan
        }

        $this->ledger->atomic(function () use ($inbound) {
            $locked = InboundTransfer::query()->whereKey($inbound->id)->lockForUpdate()->first();
            if ($locked->status !== InboundStatus::PENDIENTE) {
                return;     // ya ACREDITADA o ANULADA: sin efecto
            }
            $compensation = $this->ledger->compensationAccount();
            $accounts = $this->ledger->lockForUpdate([$locked->destination_account_id, $compensation->id]);

            $this->ledger->post(
                $locked,
                $accounts[$compensation->id],
                $accounts[$locked->destination_account_id],
                $locked->money(),
                $locked->origin_account,
                $locked->origin_account,
                'Transferencia recibida',
            );
            $this->transitions->inbound($locked, InboundStatus::ACREDITADA);
        });
    }

    private function validate(CreditTransfer $ct): ?string
    {
        if ($ct->currency !== 'USD') {
            return 'AM03';
        }
        try {
            $amount = Money::parse($ct->amount);
        } catch (\Throwable) {
            return 'AM02';
        }
        if (! $amount->isPositive()) {
            return 'AM02';
        }
        if ($ct->creditorAgent !== config('distribank.bank_code') || ! AccountCode::isValid($ct->creditorAccount)) {
            return 'AC01';
        }
        $account = Account::query()->where('code', strtoupper($ct->creditorAccount))->first();
        if ($account === null || ! $account->isClient()) {
            return 'AC01';
        }

        return $account->isActive() ? null : 'AC06';
    }

    private function statusOf(InboundTransfer $i): IsoStatus
    {
        return $i->status === InboundStatus::ANULADA
            ? IsoStatus::rejected($this->safeReason($i->reason))
            : IsoStatus::accepted();
    }

    private function safeReason(?string $reason): string
    {
        return in_array($reason, IsoStatus::REASONS, true) ? $reason : 'AB05';
    }
}
