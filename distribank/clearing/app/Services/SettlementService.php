<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\PaymentStatus;
use App\Models\IsoMessage;
use App\Models\Payment;
use App\Models\Position;
use App\Models\SettlementCycle;
use DistriBank\Iso20022\Builders\Pacs002Builder;
use DistriBank\Iso20022\Dto\IsoStatus;
use DistriBank\Iso20022\Dto\PaymentStatusReport;
use Illuminate\Support\Facades\DB;

/** RF-06.4: liquida en una transacción ACID: LIQUIDADA, posiciones de ambos participantes y notificación ACSC en la bandeja. */
class SettlementService
{
    public function __construct(
        private readonly TransitionService $transitions,
        private readonly CycleService $cycles,
    ) {
    }

    public function settle(Payment $payment): void
    {
        DB::transaction(function () use ($payment) {
            DB::statement("SET LOCAL lock_timeout = '".config('distribank.lock_timeout')."'");

            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PaymentStatus::ENTREGADA) {
                return;     // ya liquidada o rechazada
            }

            // Una orden no se liquida en un ciclo ya cerrado
            $cycle = SettlementCycle::query()->find($locked->cycle_id);
            if ($cycle->status !== SettlementCycle::ABIERTO) {
                $cycle = $this->cycles->current();
                $locked->cycle_id = $cycle->id;
            }
            $this->cycles->ensurePositions($cycle);

            // Bloqueo de las dos posiciones en orden ascendente de id (restricción 4)
            $positions = Position::query()->where('cycle_id', $cycle->id)
                ->whereIn('participant_id', [$locked->debtor_participant_id, $locked->creditor_participant_id])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('participant_id');

            $debtor = $positions[$locked->debtor_participant_id];
            $creditor = $positions[$locked->creditor_participant_id];
            $debtor->total_debits = bcadd((string) $debtor->total_debits, (string) $locked->amount, 2);
            $creditor->total_credits = bcadd((string) $creditor->total_credits, (string) $locked->amount, 2);
            foreach ([$debtor, $creditor] as $position) {
                $position->net_position = bcsub((string) $position->total_credits, (string) $position->total_debits, 2);
                $position->save();
            }

            $this->transitions->payment($locked, PaymentStatus::LIQUIDADA);

            // Notificación ACSC para el beneficiario en la bandeja de salida (misma transacción)
            $msgId = Pacs002Builder::newMsgId();
            $xml = Pacs002Builder::build(new PaymentStatusReport(
                msgId: $msgId,
                createdAt: Pacs002Builder::now(),
                originalMsgId: $locked->msg_id,
                originalMsgNameId: \DistriBank\Iso20022\Builders\Pacs008Builder::MESSAGE_ID,
                originalInstructionId: $locked->end_to_end_id,
                endToEndId: $locked->end_to_end_id,
                uetr: $locked->uetr,
                status: IsoStatus::settled(),
                instructingAgent: 'DCL',
                instructedAgent: $locked->creditor_code,
            ));
            $this->enqueue($locked, $xml, $msgId);
        });
        $payment->refresh();
    }

    /** Notificación RJCT para el beneficiario (RF-06.5: sin respuesta o conexión rechazada). */
    public function notifyRejection(Payment $payment, string $reason): void
    {
        $msgId = Pacs002Builder::newMsgId();
        $xml = Pacs002Builder::build(new PaymentStatusReport(
            msgId: $msgId,
            createdAt: Pacs002Builder::now(),
            originalMsgId: $payment->msg_id,
            originalMsgNameId: \DistriBank\Iso20022\Builders\Pacs008Builder::MESSAGE_ID,
            originalInstructionId: $payment->end_to_end_id,
            endToEndId: $payment->end_to_end_id,
            uetr: $payment->uetr,
            status: IsoStatus::rejected($reason),
            instructingAgent: 'DCL',
            instructedAgent: $payment->creditor_code,
        ));
        $this->enqueue($payment, $xml, $msgId);
    }

    private function enqueue(Payment $payment, string $xml, string $msgId): void
    {
        IsoMessage::create([
            'payment_id' => $payment->id,
            'participant_id' => $payment->creditor_participant_id,
            'message_type' => 'pacs.002',
            'direction' => 'OUT',
            'msg_id' => $msgId,
            'end_to_end_id' => $payment->end_to_end_id,
            'xml' => $xml,
            'status' => IsoMessage::PENDIENTE,
            'next_attempt_at' => now(),
            'correlation_id' => $payment->correlation_id,
            'detail' => 'notificación',
        ]);
    }
}
