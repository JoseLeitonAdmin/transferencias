<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Participant;
use App\Models\Position;
use App\Models\SettlementCycle;
use Carbon\CarbonImmutable;

/** Ciclo de compensación vigente (uno por fecha de negocio America/Guayaquil). */
class CycleService
{
    public function businessDate(): string
    {
        return CarbonImmutable::now(config('distribank.business_timezone'))->toDateString();
    }

    /**
     * Ciclo ABIERTO vigente; se crea con sus posiciones en cero si no existe. Si el ciclo de la fecha de negocio ya
     * se cerró (cierre anticipado), las órdenes nuevas van al ciclo del día siguiente: nunca a un ciclo CERRADO.
     */
    public function current(): SettlementCycle
    {
        $cycle = SettlementCycle::query()->firstOrCreate(
            ['business_date' => $this->businessDate()],
            ['status' => SettlementCycle::ABIERTO],
        );
        while ($cycle->status === SettlementCycle::CERRADO) {
            $cycle = SettlementCycle::query()->firstOrCreate(
                ['business_date' => CarbonImmutable::parse($cycle->business_date)->addDay()->toDateString()],
                ['status' => SettlementCycle::ABIERTO],
            );
        }
        $this->ensurePositions($cycle);

        return $cycle;
    }

    public function ensurePositions(SettlementCycle $cycle): void
    {
        foreach (Participant::query()->pluck('id') as $participantId) {
            Position::query()->firstOrCreate(['participant_id' => $participantId, 'cycle_id' => $cycle->id]);
        }
    }
}
