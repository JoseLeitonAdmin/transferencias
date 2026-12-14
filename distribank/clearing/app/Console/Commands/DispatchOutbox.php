<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ClearingService;
use App\Services\OutboxDispatcher;
use Illuminate\Console\Command;

class DispatchOutbox extends Command
{
    protected $signature = 'outbox:dispatch';

    protected $description = 'Entrega las notificaciones pacs.002 pendientes a los bancos (RF-10.1)';

    public function handle(OutboxDispatcher $dispatcher, ClearingService $clearing): int
    {
        $clearing->expireStale();
        $dispatcher->dispatch();

        return self::SUCCESS;
    }
}
