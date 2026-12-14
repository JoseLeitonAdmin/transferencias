<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\LedgerCheck;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * RF-10.5 en la cámara: débitos = créditos (ambos igualan lo liquidado) y cada posición coincide con sus órdenes.
 */
class VerifyLedger extends Command
{
    protected $signature = 'ledger:verify';

    protected $description = 'Verifica que las posiciones coincidan con las órdenes LIQUIDADAS';

    public function handle(): int
    {
        $totals = DB::selectOne('select coalesce(sum(total_debits),0) as debits, coalesce(sum(total_credits),0) as credits from positions');
        $settled = (string) DB::scalar("select coalesce(sum(amount),0) from payments where status = 'LIQUIDADA'");

        // Posiciones cuyo débito o crédito no coincide con las órdenes liquidadas del ciclo
        $mismatched = (int) DB::scalar("
            select count(*) from positions p
            where p.total_debits  <> coalesce((select sum(amount) from payments where status = 'LIQUIDADA' and cycle_id = p.cycle_id and debtor_participant_id = p.participant_id), 0)
               or p.total_credits <> coalesce((select sum(amount) from payments where status = 'LIQUIDADA' and cycle_id = p.cycle_id and creditor_participant_id = p.participant_id), 0)
               or p.net_position  <> p.total_credits - p.total_debits");

        $difference = bcsub((string) $totals->debits, (string) $totals->credits, 2);
        $ok = bccomp($difference, '0', 2) === 0 && bccomp((string) $totals->debits, $settled, 2) === 0 && $mismatched === 0;

        LedgerCheck::create([
            'total_debits' => $totals->debits, 'total_credits' => $totals->credits,
            'difference' => $difference, 'mismatched_accounts' => $mismatched, 'result' => $ok ? 'OK' : 'ERROR',
        ]);
        $this->line(($ok ? 'OK' : 'ERROR')." diferencia {$difference}; posiciones inconsistentes: {$mismatched}");
        if (! $ok) {
            Log::critical('ALERTA: las posiciones de la cámara son inconsistentes', ['difference' => $difference, 'mismatched' => $mismatched]);
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
