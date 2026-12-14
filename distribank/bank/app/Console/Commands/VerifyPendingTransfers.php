<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Clearing\ClearingHouseConnector;
use App\Domain\Exceptions\ClearingTimeoutException;
use App\Domain\Exceptions\ClearingUnavailableException;
use App\Domain\Exceptions\PaymentNotFoundException;
use App\Domain\TransferStatus;
use App\Models\IsoMessage;
use App\Models\Transfer;
use App\Services\CorrelationContext;
use App\Services\TransferResolutionService;
use App\Services\TransitionService;
use Illuminate\Console\Command;

/** RF-10.2 / algoritmo A-3: resuelve las transferencias EN_VERIFICACION o RETENIDA con más de 10 s. */
class VerifyPendingTransfers extends Command
{
    protected $signature = 'transfers:verify-pending';

    protected $description = 'Consulta a la cámara (IF-04) las transferencias en verificación y aplica el estado';

    public function handle(
        ClearingHouseConnector $connector,
        TransferResolutionService $resolution,
        TransitionService $transitions,
        CorrelationContext $correlation,
    ): int {
        // Una intención que nunca pasó de PENDIENTE no movió dinero: se cierra (RN-05)
        Transfer::query()->where('status', TransferStatus::PENDIENTE)->where('updated_at', '<=', now()->subMinutes(5))
            ->each(function (Transfer $t) use ($transitions, $correlation) {
                $correlation->set($t->correlation_id);
                $transitions->transfer($t, TransferStatus::RECHAZADA, 'ABANDONADA');
            });

        $pending = Transfer::query()
            ->whereIn('status', [TransferStatus::RETENIDA, TransferStatus::EN_VERIFICACION])
            ->where('type', Transfer::INTERBANCARIA)
            ->where('updated_at', '<=', now()->subSeconds(10))
            ->orderBy('updated_at')->limit(100)->get();

        foreach ($pending as $t) {
            // Si el pacs.008 aún está en la bandeja, el responsable es outbox:dispatch (nunca revertir a ciegas)
            $unsent = IsoMessage::query()->where('transfer_id', $t->id)->where('direction', 'OUT')
                ->where('status', IsoMessage::PENDIENTE)->exists();
            if ($unsent) {
                continue;
            }

            $correlation->set($t->correlation_id);
            try {
                $resolution->applyReport($t, $connector->status((string) $t->end_to_end_id));
            } catch (PaymentNotFoundException) {
                $resolution->revert($t, 'ORDEN_NO_ENCONTRADA');
            } catch (ClearingUnavailableException|ClearingTimeoutException) {
                // cámara no disponible: se reintenta en la siguiente ejecución
            }
        }

        return self::SUCCESS;
    }
}
