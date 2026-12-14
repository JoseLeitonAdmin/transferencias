<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Clearing\ClearingHouseConnector;
use App\Domain\Exceptions\ClearingTimeoutException;
use App\Domain\Exceptions\ClearingUnavailableException;
use App\Domain\Exceptions\PaymentNotFoundException;
use App\Domain\InboundStatus;
use App\Models\InboundTransfer;
use App\Services\CorrelationContext;
use App\Services\InboundCreditService;
use Illuminate\Console\Command;

/** RF-10.3: concilia los créditos PENDIENTE de más de 15 s consultando a la cámara. */
class ReconcileInbound extends Command
{
    protected $signature = 'inbound:reconcile';

    protected $description = 'Consulta a la cámara los créditos entrantes pendientes: acredita ante ACSC, anula ante RJCT';

    public function handle(ClearingHouseConnector $connector, InboundCreditService $inbound, CorrelationContext $correlation): int
    {
        $pending = InboundTransfer::query()
            ->where('status', InboundStatus::PENDIENTE)->where('created_at', '<=', now()->subSeconds(15))
            ->orderBy('id')->limit(100)->get();

        foreach ($pending as $credit) {
            $correlation->set($credit->correlation_id);
            try {
                $inbound->settle($connector->status($credit->end_to_end_id));
            } catch (PaymentNotFoundException|ClearingUnavailableException|ClearingTimeoutException) {
                // se reintenta en la siguiente ejecución
            }
        }

        return self::SUCCESS;
    }
}
