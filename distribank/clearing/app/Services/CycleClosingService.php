<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Participant;
use App\Models\Position;
use App\Models\SettlementCycle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** RF-06.7 / algoritmo A-4: posición neta multilateral y cierre del ciclo. */
class CycleClosingService
{
    public function __construct(private readonly CycleService $cycles, private readonly AuditService $audit)
    {
    }

    /**
     * Cierra el ciclo de la fecha de negocio y abre el siguiente.
     *
     * @return array{closed: bool, sum: string, cycle: int}
     */
    public function close(): array
    {
        $cycle = $this->cycles->current();

        return DB::transaction(function () use ($cycle) {
            DB::statement("SET LOCAL lock_timeout = '".config('distribank.lock_timeout')."'");

            $locked = SettlementCycle::query()->whereKey($cycle->id)->lockForUpdate()->firstOrFail();
            $this->cycles->ensurePositions($locked);
            $positions = Position::query()->where('cycle_id', $locked->id)->orderBy('id')->lockForUpdate()->get();

            $sum = '0.00';
            foreach ($positions as $p) {
                $p->net_position = bcsub((string) $p->total_credits, (string) $p->total_debits, 2);
                $p->save();
                $sum = bcadd($sum, (string) $p->net_position, 2);
            }

            // La suma de posiciones netas debe ser 0.00; si no, alerta y no se cierra
            if (bccomp($sum, '0', 2) !== 0) {
                Log::critical('ALERTA: la suma de posiciones netas no es 0.00; el ciclo no se cierra', ['cycle' => $locked->id, 'sum' => $sum]);

                return ['closed' => false, 'sum' => $sum, 'cycle' => $locked->id];
            }
            if ($locked->status === SettlementCycle::ABIERTO) {
                $locked->update(['status' => SettlementCycle::CERRADO, 'closed_at' => now()]);
                $this->audit->record('CYCLE', (string) $locked->id, 'CYCLE_CERRADO', SettlementCycle::ABIERTO, SettlementCycle::CERRADO, null, [
                    'positions' => $positions->map(fn ($p) => ['participant' => Participant::find($p->participant_id)?->code, 'net' => (string) $p->net_position])->all(),
                ]);
            }

            // Abre el ciclo del día siguiente
            $next = SettlementCycle::query()->firstOrCreate(
                ['business_date' => CarbonImmutable::parse($locked->business_date)->addDay()->toDateString()],
                ['status' => SettlementCycle::ABIERTO],
            );
            $this->cycles->ensurePositions($next);

            return ['closed' => true, 'sum' => $sum, 'cycle' => $locked->id];
        });
    }
}
