<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Clearing\ClearingHouseConnector;
use App\Models\IsoMessage;
use App\Services\InboundCreditService;
use DistriBank\Iso20022\Exceptions\InvalidIsoMessageException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** IF-02 e IF-03: mensajes que la cámara entrega al banco beneficiario (CU-08, RF-05). */
class ClearingInboundController extends Controller
{
    public function __construct(
        private readonly ClearingHouseConnector $connector,
        private readonly InboundCreditService $inbound,
    ) {
    }

    /** IF-02: pacs.008 → pacs.002 con ACCP o RJCT. */
    public function pacs008(Request $request): Response
    {
        $xml = $request->getContent();

        try {
            $ct = $this->connector->parseInbound($xml);
        } catch (InvalidIsoMessageException $e) {
            // RF-05.2: XML que incumple el XSD → RJCT FF01, registrado aunque no tenga operación asociada
            $this->connector->record('pacs.008', 'IN', 'INVALID-'.Str::uuid(), null, mb_substr($xml, 0, 65536), IsoMessage::RECIBIDO, null, null, 'FF01 '.$e->getMessage());
            $response = $this->connector->rejectInvalid($xml);

            return $this->xml($response);
        }

        [$status, $inbound] = $this->inbound->receive($ct);
        $response = $this->connector->acknowledge($ct, $status);

        $this->connector->record('pacs.008', 'IN', $ct->msgId, $ct->endToEndId, $xml, IsoMessage::RECIBIDO, $inbound, null, $status->code.($status->reason ? ' '.$status->reason : ''));
        $report = $this->connector->parseReport($response);
        $this->connector->record('pacs.002', 'OUT', $report->msgId, $ct->endToEndId, $response, IsoMessage::ENVIADO, $inbound, null, $status->code);

        return $this->xml($response);
    }

    /** IF-03: notificación pacs.002 (ACSC o RJCT) → HTTP 200. */
    public function pacs002(Request $request): Response
    {
        $xml = $request->getContent();
        try {
            $report = $this->connector->parseReport($xml);
        } catch (InvalidIsoMessageException $e) {
            $this->connector->record('pacs.002', 'IN', 'INVALID-'.Str::uuid(), null, mb_substr($xml, 0, 65536), IsoMessage::RECIBIDO, null, null, 'FF01 '.$e->getMessage());

            return response('<error>FF01</error>', 422, ['Content-Type' => 'application/xml; charset=UTF-8']);
        }

        $inbound = \App\Models\InboundTransfer::query()->where('uetr', $report->uetr)->first();
        $this->connector->record('pacs.002', 'IN', $report->msgId, $report->endToEndId, $xml, IsoMessage::RECIBIDO, $inbound, null, $report->status->code);
        $this->inbound->settle($report);

        return response('<ok/>', 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    private function xml(string $body): Response
    {
        return response($body, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
