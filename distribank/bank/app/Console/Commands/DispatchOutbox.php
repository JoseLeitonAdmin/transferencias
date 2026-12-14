<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Clearing\ClearingHouseConnector;
use App\Domain\Exceptions\ClearingTimeoutException;
use App\Domain\Exceptions\ClearingUnavailableException;
use App\Models\IsoMessage;
use App\Models\Transfer;
use App\Services\TransferResolutionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** RF-10.1 / algoritmo A-2: envía la bandeja de salida con espera exponencial; a las 24 h, FALLIDO. */
class DispatchOutbox extends Command
{
    protected $signature = 'outbox:dispatch';

    protected $description = 'Envía los pacs.008 pendientes de la bandeja de salida a la cámara';

    public function handle(ClearingHouseConnector $connector, TransferResolutionService $resolution): int
    {
        // Selección bajo FOR UPDATE SKIP LOCKED; el arrendamiento de 15 s evita envíos duplicados
        $messages = DB::transaction(function () {
            $rows = IsoMessage::query()
                ->where('status', IsoMessage::PENDIENTE)->where('direction', 'OUT')->where('message_type', 'pacs.008')
                ->where('next_attempt_at', '<=', now())
                ->orderBy('id')->limit(50)->lock('FOR UPDATE SKIP LOCKED')->get();
            foreach ($rows as $m) {
                $m->update(['next_attempt_at' => now()->addSeconds(15)]);
            }

            return $rows;
        });

        foreach ($messages as $message) {
            $transfer = Transfer::query()->find($message->transfer_id);
            if ($transfer === null || ! $transfer->status->isIntermediate()) {
                $message->update(['status' => IsoMessage::CANCELADO]);

                continue;
            }

            try {
                $resolution->applyReport($transfer, $connector->send($message));
            } catch (ClearingUnavailableException $e) {
                $resolution->revert($transfer, $e->reason);
            } catch (ClearingTimeoutException) {
                $resolution->markVerifying($transfer);
            } catch (Throwable $e) {
                $this->reschedule($message, $transfer, $resolution, $e);
            }
        }

        return self::SUCCESS;
    }

    private function reschedule(IsoMessage $message, Transfer $transfer, TransferResolutionService $resolution, Throwable $e): void
    {
        $attempts = $message->attempts + 1;
        Log::error('Fallo al despachar la bandeja de salida', ['msg_id' => $message->msg_id, 'error' => $e->getMessage()]);

        if ($message->created_at->lt(now()->subHours(24))) {
            $message->update(['status' => IsoMessage::FALLIDO, 'attempts' => $attempts]);
            Log::critical('ALERTA: mensaje ISO FALLIDO tras 24 h', ['msg_id' => $message->msg_id]);
            $resolution->revert($transfer, 'CAMARA_NO_DISPONIBLE');   // nunca llegó a la cámara: se restituye (RN-05)

            return;
        }
        $message->update([
            'attempts' => $attempts,
            'next_attempt_at' => now()->addSeconds(min(5 * (2 ** max($attempts - 1, 0)), 300)),
        ]);
    }
}
