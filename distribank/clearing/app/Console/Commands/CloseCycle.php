<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\CycleClosingService;
use Illuminate\Console\Command;

class CloseCycle extends Command
{
    protected $signature = 'clearing:close-cycle';

    protected $description = 'Calcula las posiciones netas multilaterales y cierra el ciclo (RF-10.4)';

    public function handle(CycleClosingService $closing): int
    {
        $r = $closing->close();
        $this->line(($r['closed'] ? 'CERRADO' : 'NO CERRADO')." ciclo {$r['cycle']}, suma de posiciones netas {$r['sum']}");

        return $r['closed'] ? self::SUCCESS : self::FAILURE;
    }
}
