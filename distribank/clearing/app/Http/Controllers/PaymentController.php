<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Exceptions\SenderMismatchException;
use App\Models\Participant;
use App\Models\Payment;
use App\Services\ClearingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** IF-01 (recepción de pacs.008) e IF-04 (consulta de estado). */
class PaymentController extends Controller
{
    public function __construct(private readonly ClearingService $clearing)
    {
    }

    public function receive(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        /** @var Participant $sender */
        $sender = $request->attributes->get('participant');

        try {
            $xml = $this->clearing->process($request->getContent(), $sender);
        } catch (SenderMismatchException $e) {
            Log::channel('security')->warning('instg_agt_mismatch', ['sender' => $sender->code]);

            return response()->json(['message' => $e->getMessage()], 403);
        }

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function status(Request $request, string $endToEndId): \Symfony\Component\HttpFoundation\Response
    {
        /** @var Participant $requester */
        $requester = $request->attributes->get('participant');

        $payment = Payment::query()
            ->where('end_to_end_id', $endToEndId)
            ->where(fn ($q) => $q->where('debtor_participant_id', $requester->id)->orWhere('creditor_participant_id', $requester->id))
            ->orderByDesc('id')->first();

        if ($payment === null) {
            return response()->json(['message' => 'Orden no encontrada.'], 404);
        }

        return response($this->clearing->statusReport($payment, $requester), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
