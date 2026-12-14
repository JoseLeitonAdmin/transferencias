<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Money;
use App\Events\BalanceUpdated;
use App\Events\TransferStatusChanged;
use App\Models\Account;
use App\Models\InboundTransfer;
use App\Models\Transfer;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Observer sobre las transiciones y los asientos: difunde por Reverb. Si Reverb no está disponible
 * el error se registra y la operación ya confirmada no se ve afectada (DDS 4.16.5).
 */
class RealtimeNotifier
{
    public function transferChanged(Transfer $t): void
    {
        $this->dispatch(new TransferStatusChanged(
            userId: (int) $t->user_id,
            kind: 'TRANSFER',
            id: (string) $t->id,
            status: $t->status->value,
            reason: $t->reason,
            amount: (string) $t->amount,
            counterpart: $t->destination_code,
            at: now()->toIso8601String(),
        ));
    }

    public function inboundChanged(InboundTransfer $i): void
    {
        $userId = $i->destination()->value('user_id');
        if ($userId === null) {
            return;
        }
        $this->dispatch(new TransferStatusChanged(
            userId: (int) $userId,
            kind: 'INBOUND',
            id: (string) $i->id,
            status: $i->status->value,
            reason: $i->reason,
            amount: (string) $i->amount,
            counterpart: $i->origin_account,
            at: now()->toIso8601String(),
        ));
    }

    public function balanceUpdated(Account $account, string $entryType, Money $amount, ?string $counterpart, string $memo): void
    {
        if ($account->user_id === null) {
            return;
        }
        $this->dispatch(new BalanceUpdated(
            userId: (int) $account->user_id,
            accountCode: $account->code,
            balance: (string) $account->balance,
            entryType: $entryType,
            amount: $amount->amount,
            counterpart: $counterpart,
            memo: $memo,
        ));
    }

    /**
     * El evento ya viene armado con el estado actual (no se relee el modelo después). Se difunde tras enviar la
     * respuesta HTTP (defer) para que la latencia de Reverb no se sume a la de la transferencia.
     */
    private function dispatch(object $event): void
    {
        defer(function () use ($event): void {
            try {
                event($event);
            } catch (Throwable $e) {
                Log::warning('No se pudo difundir el evento en tiempo real', ['error' => $e->getMessage()]);
            }
        });
    }
}
