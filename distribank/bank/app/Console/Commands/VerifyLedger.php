<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\LedgerCheck;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** RF-10.5: suma de débitos = suma de créditos y cada saldo coincide con sus asientos. */
class VerifyLedger extends Command
{
    protected $signature = 'ledger:verify';

    protected $description = 'Verifica la partida doble y los saldos contra los asientos';

    public function handle(): int
    {
        $totals = DB::selectOne("
            select coalesce(sum(amount) filter (where entry_type = 'DEBITO'), 0) as debits,
                   coalesce(sum(amount) filter (where entry_type = 'CREDITO'), 0) as credits
            from ledger_entries");
        $mismatched = (int) DB::scalar("
            select count(*) from accounts a
            where a.balance <> coalesce((select sum(case when e.entry_type = 'CREDITO' then e.amount else -e.amount end)
                                         from ledger_entries e where e.account_id = a.id), 0)");

        $difference = bcsub((string) $totals->debits, (string) $totals->credits, 2);
        $ok = bccomp($difference, '0', 2) === 0 && $mismatched === 0;

        LedgerCheck::create([
            'total_debits' => $totals->debits, 'total_credits' => $totals->credits,
            'difference' => $difference, 'mismatched_accounts' => $mismatched, 'result' => $ok ? 'OK' : 'ERROR',
        ]);

        $this->line(($ok ? 'OK' : 'ERROR')." diferencia {$difference}; cuentas con saldo inconsistente: {$mismatched}");
        if (! $ok) {
            Log::critical('ALERTA: el libro mayor es inconsistente', ['difference' => $difference, 'mismatched' => $mismatched]);
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
