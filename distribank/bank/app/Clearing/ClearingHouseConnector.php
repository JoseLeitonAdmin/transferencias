<?php

declare(strict_types=1);

namespace App\Clearing;

use App\Domain\Exceptions\ClearingTimeoutException;
use App\Domain\Exceptions\ClearingUnavailableException;
use App\Domain\Exceptions\PaymentNotFoundException;
use App\Models\InboundTransfer;
use App\Models\IsoMessage;
use App\Models\Transfer;
use App\Services\CorrelationContext;
use DistriBank\Iso20022\Builders\Pacs002Builder;
use DistriBank\Iso20022\Builders\Pacs008Builder;
use DistriBank\Iso20022\Dto\CreditTransfer;
use DistriBank\Iso20022\Dto\IsoStatus;
use DistriBank\Iso20022\Dto\PaymentStatusReport;
use DistriBank\Iso20022\Exceptions\InvalidIsoMessageException;
use DistriBank\Iso20022\IsoXmlValidator;
use DistriBank\Iso20022\Parsers\Pacs002Parser;
use DistriBank\Iso20022\Parsers\Pacs008Parser;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;

/**
 * Facade (RF-05): aísla al resto de la aplicación del formato ISO 20022 y del transporte hacia la cámara.
 * Construye, valida contra el XSD, firma (vía transporte), envía, recibe y registra los mensajes.
 */
class ClearingHouseConnector
{
    public const PACS008_PATH = '/api/clearing/v1/payments';

    public function __construct(
        private readonly IsoXmlValidator $validator,
        private readonly Pacs008Parser $pacs008Parser,
        private readonly Pacs002Parser $pacs002Parser,
        private readonly ClearingHttpTransport $transport,
        private readonly CorrelationContext $correlation,
    ) {
    }

    /**
     * Construye el pacs.008 de la transferencia, lo valida contra el XSD y lo deja en la bandeja de salida.
     * Debe invocarse dentro de la transacción de retención (RF-04.2). Asigna EndToEndId y UETR (RF-05.3).
     */
    public function enqueue(Transfer $t, string $debtorName, string $originCode): IsoMessage
    {
        $bank = (string) config('distribank.bank_code');
        $e2e = 'E'.bin2hex(random_bytes(16));
        $uetr = Uuid::uuid4()->toString();   // el XSD exige UUID versión 4
        $msgId = Pacs002Builder::newMsgId();

        $ct = new CreditTransfer(
            msgId: $msgId,
            createdAt: Pacs002Builder::now(),
            instructionId: str_replace('-', '', (string) $t->id),
            endToEndId: $e2e,
            uetr: $uetr,
            amount: (string) $t->amount,
            currency: 'USD',
            settlementDate: gmdate('Y-m-d'),
            instructingAgent: $bank,
            instructedAgent: (string) config('distribank.clearing.code'),
            debtorAgent: $bank,
            creditorAgent: substr($t->destination_code, 2, 4),
            debtorName: $debtorName,
            debtorAccount: $originCode,
            creditorName: null,
            creditorAccount: $t->destination_code,
            remittance: $t->description,
        );

        $xml = Pacs008Builder::fromCreditTransfer($ct)->build();
        $this->validator->validate($xml, IsoXmlValidator::PACS_008);   // RF-05.1

        $t->end_to_end_id = $e2e;
        $t->uetr = $uetr;
        $t->save();

        // Margen de 10 s: durante ese tiempo el envío directo es el responsable; después, el Scheduler.
        return IsoMessage::create([
            'transfer_id' => $t->id,
            'message_type' => 'pacs.008',
            'direction' => 'OUT',
            'msg_id' => $msgId,
            'end_to_end_id' => $e2e,
            'xml' => $xml,
            'status' => IsoMessage::PENDIENTE,
            'next_attempt_at' => now()->addSeconds(10),
            'correlation_id' => $t->correlation_id,
        ]);
    }

    /**
     * IF-01: envía el pacs.008 y devuelve el pacs.002 como objeto de dominio.
     *
     * @throws ClearingUnavailableException conexión rechazada o cámara no autorizada: nada se procesó
     * @throws ClearingTimeoutException     sin respuesta tras aceptar la conexión: estado desconocido
     */
    public function send(IsoMessage $message): PaymentStatusReport
    {
        $this->correlation->set($message->correlation_id);
        $message->increment('attempts');

        try {
            $response = $this->transport->post(self::PACS008_PATH, $message->xml);
        } catch (ClearingUnavailableException|ClearingTimeoutException $e) {
            // Sin respuesta tras aceptar la conexión: la cámara pudo recibirlo, no se reenvía desde la bandeja.
            $message->update(['detail' => $e->reason] + ($e instanceof ClearingTimeoutException ? ['status' => IsoMessage::ENVIADO] : []));
            $this->logIso('error', 'pacs.008 no entregado', $message, ['reason' => $e->reason]);
            throw $e;
        }

        $message->update(['status' => IsoMessage::ENVIADO, 'response_ms' => $response->elapsedMs, 'detail' => 'HTTP '.$response->status]);
        $this->logIso('info', 'pacs.008 enviado', $message, ['http' => $response->status, 'ms' => $response->elapsedMs]);

        return $this->reportFrom($response, $message->transfer_id, $message->inbound_transfer_id);
    }

    /** IF-04: consulta el estado vigente de la orden. 404 → PaymentNotFoundException. */
    public function status(string $endToEndId): PaymentStatusReport
    {
        $response = $this->transport->get(self::PACS008_PATH.'/'.rawurlencode($endToEndId));
        if ($response->status === 404) {
            throw new PaymentNotFoundException();
        }

        return $this->reportFrom($response, null, null);
    }

    /** RF-05.2: valida el pacs.008 recibido contra el XSD. @throws InvalidIsoMessageException */
    public function parseInbound(string $xml): CreditTransfer
    {
        return $this->pacs008Parser->parse($xml);
    }

    /** @throws InvalidIsoMessageException */
    public function parseReport(string $xml): PaymentStatusReport
    {
        return $this->pacs002Parser->parse($xml);
    }

    /** Arma y valida el pacs.002 de respuesta a un pacs.008 recibido. */
    public function acknowledge(CreditTransfer $ct, IsoStatus $status): string
    {
        return $this->buildReport($ct->msgId, $ct->instructionId, $ct->endToEndId, $ct->uetr, $status);
    }

    /** pacs.002 de rechazo FF01 cuando el XML recibido no se pudo interpretar (identificadores en mejor esfuerzo). */
    public function rejectInvalid(string $rawXml): string
    {
        $pick = static function (string $tag) use ($rawXml): ?string {
            return preg_match('#<(?:\w+:)?'.$tag.'>\s*([^<\s][^<]*)\s*</#', $rawXml, $m) === 1 ? trim($m[1]) : null;
        };
        $uetr = $pick('UETR');
        $uetr = ($uetr !== null && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/', $uetr) === 1)
            ? $uetr : '00000000-0000-4000-8000-000000000000';
        $msgId = substr($pick('MsgId') ?? 'DESCONOCIDO', 0, 35);
        $e2e = substr($pick('EndToEndId') ?? 'DESCONOCIDO', 0, 35);

        return $this->buildReport($msgId, $e2e, $e2e, $uetr, IsoStatus::rejected('FF01'));
    }

    /** RF-05.6: registra cada mensaje enviado o recibido. Es idempotente por (dirección, MsgId). */
    public function record(
        string $type,
        string $direction,
        string $msgId,
        ?string $e2e,
        string $xml,
        string $status,
        InboundTransfer|Transfer|null $owner = null,
        ?int $responseMs = null,
        ?string $detail = null,
    ): void {
        IsoMessage::query()->insertOrIgnore([
            'transfer_id' => $owner instanceof Transfer ? $owner->id : null,
            'inbound_transfer_id' => $owner instanceof InboundTransfer ? $owner->id : null,
            'message_type' => $type,
            'direction' => $direction,
            'msg_id' => $msgId,
            'end_to_end_id' => $e2e,
            'xml' => $xml,
            'status' => $status,
            'attempts' => 0,
            'correlation_id' => $this->correlation->id(),
            'response_ms' => $responseMs,
            'detail' => $detail,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Log::channel('iso')->info('mensaje '.$type.' '.$direction, [
            'msg_id' => $msgId, 'end_to_end_id' => $e2e, 'status' => $status, 'ms' => $responseMs, 'detail' => $detail,
        ]);
    }

    private function reportFrom(TransportResponse $response, ?string $transferId, ?int $inboundId): PaymentStatusReport
    {
        if (! $response->isXml()) {
            // Sin XML: 401/403/etc. significa que la cámara rechazó antes de procesar; 5xx es estado desconocido.
            if ($response->status >= 500 || $response->status === 0) {
                throw new ClearingTimeoutException('RESPUESTA_INVALIDA', 'Respuesta no válida de la cámara.');
            }
            throw new ClearingUnavailableException('CAMARA_NO_DISPONIBLE', 'La cámara rechazó la solicitud (HTTP '.$response->status.').');
        }

        try {
            $report = $this->parseReport($response->body);
        } catch (InvalidIsoMessageException) {
            throw new ClearingTimeoutException('RESPUESTA_INVALIDA', 'pacs.002 inválido recibido de la cámara.');
        }

        $this->record(
            'pacs.002',
            'IN',
            $report->msgId,
            $report->endToEndId,
            $response->body,
            IsoMessage::RECIBIDO,
            $transferId !== null ? Transfer::find($transferId) : null,
            $response->elapsedMs,
            $report->status->code.($report->status->reason ? ' '.$report->status->reason : '')
        );

        return $report;
    }

    private function buildReport(string $origMsgId, string $instrId, string $e2e, string $uetr, IsoStatus $status): string
    {
        $xml = Pacs002Builder::build(new PaymentStatusReport(
            msgId: Pacs002Builder::newMsgId(),
            createdAt: Pacs002Builder::now(),
            originalMsgId: $origMsgId,
            originalMsgNameId: \DistriBank\Iso20022\Builders\Pacs008Builder::MESSAGE_ID,
            originalInstructionId: $instrId,
            endToEndId: $e2e,
            uetr: $uetr,
            status: $status,
            instructingAgent: (string) config('distribank.bank_code'),
            instructedAgent: (string) config('distribank.clearing.code'),
        ));
        $this->validator->validate($xml, IsoXmlValidator::PACS_002);

        return $xml;
    }

    /** @param array<string,mixed> $context */
    private function logIso(string $level, string $message, IsoMessage $m, array $context = []): void
    {
        Log::channel('iso')->{$level}($message, ['msg_id' => $m->msg_id, 'end_to_end_id' => $m->end_to_end_id] + $context);
    }
}
