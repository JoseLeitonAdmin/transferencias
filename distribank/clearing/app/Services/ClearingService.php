<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Exceptions\DuplicatePaymentException;
use App\Domain\Exceptions\ParticipantOfflineException;
use App\Domain\Exceptions\ParticipantTimeoutException;
use App\Domain\Exceptions\PaymentRejectedException;
use App\Domain\PaymentStatus;
use App\Gateway\ParticipantGateway;
use App\Models\IsoMessage;
use App\Models\Participant;
use App\Models\Payment;
use App\Validation\PaymentValidator;
use App\Validation\ValidationContext;
use DistriBank\Iso20022\Builders\Pacs002Builder;
use DistriBank\Iso20022\Dto\CreditTransfer;
use DistriBank\Iso20022\Dto\IsoStatus;
use DistriBank\Iso20022\Dto\PaymentStatusReport;
use DistriBank\Iso20022\Exceptions\InvalidIsoMessageException;
use DistriBank\Iso20022\IsoXmlValidator;
use DistriBank\Iso20022\Parsers\Pacs002Parser;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Ciclo de vida de la orden (CU-11): valida, registra, entrega al beneficiario, liquida y responde.
 * Ninguna llamada HTTP se hace con una transacción abierta (restricción 5).
 */
class ClearingService
{
    public function __construct(
        private readonly PaymentValidator $validator,
        private readonly SettlementService $settlement,
        private readonly ParticipantGateway $gateway,
        private readonly TransitionService $transitions,
        private readonly CycleService $cycles,
        private readonly CorrelationContext $correlation,
        private readonly IsoXmlValidator $xsd,
        private readonly Pacs002Parser $pacs002Parser,
    ) {
    }

    /** Procesa un pacs.008 del banco ordenante y devuelve el pacs.002 con el estado final. */
    public function process(string $xml, Participant $sender): string
    {
        $started = hrtime(true);
        $context = new ValidationContext($xml, $sender);

        try {
            $this->validator->validate($context);
        } catch (DuplicatePaymentException $e) {
            return $this->storedResponse($e->payment, $sender, $context->transfer);   // RF-06.8
        } catch (PaymentRejectedException $e) {
            return $this->reject($context, $e->reasonCode, $e->getMessage());
        }

        $ct = $context->transfer;
        $creditor = $context->creditor;

        try {
            $payment = Payment::create([
                'debtor_participant_id' => $sender->id,
                'creditor_participant_id' => $creditor->id,
                'creditor_code' => $creditor->code,
                'cycle_id' => $this->cycles->current()->id,
                'msg_id' => $ct->msgId,
                'end_to_end_id' => $ct->endToEndId,
                'uetr' => $ct->uetr,
                'payload_hash' => $ct->contentHash(),
                'amount' => $ct->amount,
                'status' => PaymentStatus::RECIBIDA,
                'correlation_id' => $this->correlation->id(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Carrera con el mismo UETR: se devuelve lo ya emitido
            return $this->storedResponse(Payment::query()->where('uetr', $ct->uetr)->firstOrFail(), $sender, $ct);
        }
        $payment->setRelation('debtor', $sender)->setRelation('creditor', $creditor);
        $this->audit($payment, 'PAYMENT_RECIBIDA');
        $this->record($payment, $sender, 'pacs.008', 'IN', $ct->msgId, $xml, IsoMessage::RECIBIDO);

        // Entrega al beneficiario (IF-02). El estado ENTREGADA queda confirmado antes de la llamada HTTP
        $this->transitions->payment($payment, PaymentStatus::ENTREGADA);
        $deliveryStart = hrtime(true);
        try {
            $beneficiaryXml = $this->gateway->deliverPacs008($creditor, $xml);
            $outcome = $this->interpret($beneficiaryXml, $payment, $creditor, (int) ((hrtime(true) - $deliveryStart) / 1_000_000));
        } catch (ParticipantOfflineException $e) {
            $outcome = IsoStatus::rejected($e::REASON);          // AB08: participante fuera de línea
        } catch (ParticipantTimeoutException $e) {
            $outcome = IsoStatus::rejected($e::REASON);          // AB05: tiempo agotado
        }
        $this->record($payment, $creditor, 'pacs.008', 'OUT', $ct->msgId, $xml, IsoMessage::ENVIADO, (int) ((hrtime(true) - $deliveryStart) / 1_000_000));

        if ($outcome->isAccepted()) {
            $this->settlement->settle($payment);                  // ACSC (RF-06.4)
            $final = $payment->status === PaymentStatus::LIQUIDADA ? IsoStatus::settled() : IsoStatus::rejected((string) $payment->reason_code ?: 'AB05');
        } else {
            $reason = (string) $outcome->reason;
            $this->transitions->payment($payment, PaymentStatus::RECHAZADA, $reason);
            // RF-06.5: si no respondió o rechazó la conexión, el beneficiario recibirá RJCT por la bandeja
            if (in_array($reason, [ParticipantOfflineException::REASON, ParticipantTimeoutException::REASON], true)) {
                $this->settlement->notifyRejection($payment, $reason);
            }
            $final = $outcome;
        }

        $response = $this->buildReport($ct, $final, $sender);
        $this->record($payment, $sender, 'pacs.002', 'OUT', $this->msgIdOf($response), $response, IsoMessage::ENVIADO, (int) ((hrtime(true) - $started) / 1_000_000), $final->code);

        return $response;
    }

    /**
     * Recuperación: una orden que quedó RECIBIDA/ENTREGADA más de 30 s (p. ej. la cámara se reinició a mitad de
     * proceso) no se queda en estado intermedio (RN-05): se rechaza con AB05 y se notifica al beneficiario.
     */
    public function expireStale(): int
    {
        $count = 0;
        Payment::query()->whereIn('status', [PaymentStatus::RECIBIDA, PaymentStatus::ENTREGADA])
            ->where('updated_at', '<=', now()->subSeconds(30))->orderBy('id')->limit(50)->get()
            ->each(function (Payment $p) use (&$count) {
                $this->correlation->set($p->correlation_id);
                $this->transitions->payment($p, PaymentStatus::RECHAZADA, ParticipantTimeoutException::REASON, ['recovery' => 'orden vencida']);
                if ($p->creditor_participant_id !== null) {
                    $this->settlement->notifyRejection($p, ParticipantTimeoutException::REASON);
                }
                $count++;
            });

        return $count;
    }

    /** IF-04: estado vigente de una orden. */
    public function statusReport(Payment $payment, Participant $requester): string
    {
        $status = match ($payment->status) {
            PaymentStatus::LIQUIDADA => IsoStatus::settled(),
            PaymentStatus::RECHAZADA => IsoStatus::rejected($this->reasonOf($payment)),
            default => IsoStatus::pending(),
        };

        $xml = Pacs002Builder::build(new PaymentStatusReport(
            msgId: Pacs002Builder::newMsgId(),
            createdAt: Pacs002Builder::now(),
            originalMsgId: $payment->msg_id,
            originalMsgNameId: \DistriBank\Iso20022\Builders\Pacs008Builder::MESSAGE_ID,
            originalInstructionId: $payment->end_to_end_id,
            endToEndId: $payment->end_to_end_id,
            uetr: $payment->uetr,
            status: $status,
            instructingAgent: 'DCL',
            instructedAgent: $requester->code,
        ));
        $this->xsd->validate($xml, IsoXmlValidator::PACS_002);

        return $xml;
    }

    /** Orden rechazada por una regla. Se registra la orden RECHAZADA salvo FF01 y AM05 (sin identificadores confiables). */
    private function reject(ValidationContext $c, string $code, string $detail): string
    {
        $ct = $c->transfer;
        $payment = null;

        if ($ct !== null && ! in_array($code, ['FF01', 'AM05'], true)) {
            try {
                $payment = Payment::create([
                    'debtor_participant_id' => $c->sender->id,
                    'creditor_participant_id' => $c->creditor?->id,
                    'creditor_code' => $ct->creditorAgent,
                    'cycle_id' => $this->cycles->current()->id,
                    'msg_id' => $ct->msgId,
                    'end_to_end_id' => $ct->endToEndId,
                    'uetr' => $ct->uetr,
                    'payload_hash' => $ct->contentHash(),
                    'amount' => preg_match('/^\d{1,16}(\.\d{1,2})?$/', $ct->amount) === 1 ? $ct->amount : '0.00',
                    'status' => PaymentStatus::RECIBIDA,
                    'reason_code' => $code,
                    'correlation_id' => $this->correlation->id(),
                ]);
                $this->audit($payment, 'PAYMENT_RECIBIDA');
                $this->transitions->payment($payment, PaymentStatus::RECHAZADA, $code, ['rule' => $detail]);
            } catch (UniqueConstraintViolationException) {
                $payment = null;
            }
        }
        Log::channel('iso')->warning('pacs.008 rechazado', ['reason' => $code, 'detail' => $detail, 'sender' => $c->sender->code]);

        $inMsgId = $ct !== null ? $ct->msgId : 'INVALID-'.Str::uuid();
        $this->record($payment, $c->sender, 'pacs.008', 'IN', $inMsgId, mb_substr($c->xml, 0, 65536), IsoMessage::RECIBIDO, null, null, $code.' '.mb_substr($detail, 0, 200));

        $response = $ct !== null
            ? $this->buildReport($ct, IsoStatus::rejected($code), $c->sender)
            : $this->rejectInvalid($c->xml, $c->sender);
        $this->record($payment, $c->sender, 'pacs.002', 'OUT', $this->msgIdOf($response), $response, IsoMessage::ENVIADO, null, $code);

        return $response;
    }

    /** Respuesta ya emitida para una orden repetida con el mismo contenido (idempotencia, RF-06.8). */
    private function storedResponse(Payment $payment, Participant $sender, ?CreditTransfer $ct): string
    {
        $stored = IsoMessage::query()->where('payment_id', $payment->id)->where('participant_id', $sender->id)
            ->where('message_type', 'pacs.002')->where('direction', 'OUT')->orderByDesc('id')->first();

        return $stored !== null ? $stored->xml : $this->statusReport($payment, $sender);
    }

    private function interpret(string $xml, Payment $payment, Participant $creditor, int $ms): IsoStatus
    {
        try {
            $report = $this->pacs002Parser->parse($xml);
        } catch (InvalidIsoMessageException) {
            $this->record($payment, $creditor, 'pacs.002', 'IN', 'INVALID-'.Str::uuid(), mb_substr($xml, 0, 65536), IsoMessage::RECIBIDO, $ms, null, 'respuesta inválida del beneficiario');

            return IsoStatus::rejected(ParticipantTimeoutException::REASON);
        }
        $this->record($payment, $creditor, 'pacs.002', 'IN', $report->msgId, $xml, IsoMessage::RECIBIDO, $ms, $report->status->code.($report->status->reason ? ' '.$report->status->reason : ''));

        if ($report->status->isAccepted()) {
            return IsoStatus::accepted();
        }
        if ($report->status->isRejected()) {
            return $report->status;                          // RF-06.5: propaga el mismo código
        }

        return IsoStatus::rejected(ParticipantTimeoutException::REASON);
    }

    private function reasonOf(Payment $payment): string
    {
        return in_array($payment->reason_code, IsoStatus::REASONS, true) ? $payment->reason_code : 'AB05';
    }

    private function buildReport(CreditTransfer $ct, IsoStatus $status, Participant $sender): string
    {
        $xml = Pacs002Builder::build(new PaymentStatusReport(
            msgId: Pacs002Builder::newMsgId(),
            createdAt: Pacs002Builder::now(),
            originalMsgId: $ct->msgId,
            originalMsgNameId: \DistriBank\Iso20022\Builders\Pacs008Builder::MESSAGE_ID,
            originalInstructionId: $ct->instructionId,
            endToEndId: $ct->endToEndId,
            uetr: $ct->uetr,
            status: $status,
            instructingAgent: 'DCL',
            instructedAgent: $sender->code,
        ));
        $this->xsd->validate($xml, IsoXmlValidator::PACS_002);

        return $xml;
    }

    /** pacs.002 FF01 con identificadores en mejor esfuerzo cuando el XML no es válido. */
    private function rejectInvalid(string $raw, Participant $sender): string
    {
        $pick = static fn (string $tag): ?string => preg_match('#<(?:\w+:)?'.$tag.'>\s*([^<\s][^<]*)\s*</#', $raw, $m) === 1 ? trim($m[1]) : null;
        $uetr = $pick('UETR');
        $uetr = ($uetr !== null && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/', $uetr) === 1) ? $uetr : '00000000-0000-4000-8000-000000000000';
        $e2e = substr($pick('EndToEndId') ?? 'DESCONOCIDO', 0, 35);

        $xml = Pacs002Builder::build(new PaymentStatusReport(
            msgId: Pacs002Builder::newMsgId(),
            createdAt: Pacs002Builder::now(),
            originalMsgId: substr($pick('MsgId') ?? 'DESCONOCIDO', 0, 35),
            originalMsgNameId: \DistriBank\Iso20022\Builders\Pacs008Builder::MESSAGE_ID,
            originalInstructionId: $e2e,
            endToEndId: $e2e,
            uetr: $uetr,
            status: IsoStatus::rejected('FF01'),
            instructingAgent: 'DCL',
            instructedAgent: $sender->code,
        ));

        return $xml;
    }

    private function msgIdOf(string $xml): string
    {
        $dom = new \DOMDocument();
        $dom->loadXML($xml, LIBXML_NONET);
        $node = $dom->getElementsByTagName('MsgId')->item(0);

        return $node !== null ? $node->textContent : (string) Str::uuid();
    }

    private function audit(Payment $payment, string $event): void
    {
        app(AuditService::class)->record('PAYMENT', (string) $payment->id, $event, null, 'RECIBIDA', null, ['end_to_end_id' => $payment->end_to_end_id], $payment->correlation_id);
    }

    private function record(?Payment $payment, Participant $participant, string $type, string $direction, string $msgId, string $xml, string $status, ?int $ms = null, ?string $detail = null, ?string $extra = null): void
    {
        IsoMessage::query()->insertOrIgnore([
            'payment_id' => $payment?->id,
            'participant_id' => $participant->id,
            'message_type' => $type,
            'direction' => $direction,
            'msg_id' => $msgId,
            'end_to_end_id' => $payment?->end_to_end_id,
            'xml' => $xml,
            'status' => $status,
            'attempts' => 0,
            'correlation_id' => $this->correlation->id(),
            'response_ms' => $ms,
            'detail' => $extra ?? $detail,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Log::channel('iso')->info("mensaje {$type} {$direction}", ['msg_id' => $msgId, 'participant' => $participant->code, 'ms' => $ms, 'detail' => $extra ?? $detail]);
    }
}
