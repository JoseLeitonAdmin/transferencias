<?php

declare(strict_types=1);

namespace App\Services;

use App\Gateway\ParticipantGateway;
use App\Models\IsoMessage;
use App\Models\Participant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** RF-10.1 / algoritmo A-2: entrega las notificaciones pendientes con espera exponencial (5 s, 10 s, 20 s… hasta 5 min). */
class OutboxDispatcher
{
    public function __construct(private readonly ParticipantGateway $gateway, private readonly CorrelationContext $correlation)
    {
    }

    public function dispatch(): int
    {
        $messages = DB::transaction(function () {
            $rows = IsoMessage::query()
                ->where('status', IsoMessage::PENDIENTE)->where('direction', 'OUT')->where('message_type', 'pacs.002')
                ->where('next_attempt_at', '<=', now())
                ->orderBy('id')->limit(50)->lock('FOR UPDATE SKIP LOCKED')->get();
            foreach ($rows as $m) {
                $m->update(['next_attempt_at' => now()->addSeconds(15)]);   // arrendamiento
            }

            return $rows;
        });

        $sent = 0;
        foreach ($messages as $message) {
            $this->correlation->set($message->correlation_id);
            $participant = Participant::query()->findOrFail($message->participant_id);
            try {
                $this->gateway->notifyPacs002($participant, $message->xml);
                $message->update(['status' => IsoMessage::ENVIADO, 'attempts' => $message->attempts + 1, 'detail' => 'entregado']);
                Log::channel('iso')->info('pacs.002 entregado', ['msg_id' => $message->msg_id, 'participant' => $participant->code]);
                $sent++;
            } catch (Throwable $e) {
                $attempts = $message->attempts + 1;
                if ($message->created_at->lt(now()->subHours(24))) {
                    $message->update(['status' => IsoMessage::FALLIDO, 'attempts' => $attempts]);
                    Log::critical('ALERTA: notificación ISO FALLIDA tras 24 h', ['msg_id' => $message->msg_id, 'participant' => $participant->code]);

                    continue;
                }
                $message->update([
                    'attempts' => $attempts,
                    'next_attempt_at' => now()->addSeconds(min(5 * (2 ** ($attempts - 1)), 300)),
                    'detail' => mb_substr($e->getMessage(), 0, 200),
                ]);
                Log::warning('Entrega diferida: se reprograma', ['msg_id' => $message->msg_id, 'attempts' => $attempts]);
            }
        }

        return $sent;
    }
}
