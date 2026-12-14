<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Exceptions\InsufficientFundsException;
use App\Domain\Money;
use App\Models\Account;
use App\Models\InboundTransfer;
use App\Models\LedgerEntry;
use App\Models\Transfer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Partida doble con bloqueo pesimista (RN-01, restricción 4). Única clase que modifica saldos.
 */
class LedgerService
{
    public function __construct(private readonly RealtimeNotifier $notifier)
    {
    }

    /** Transacción ACID con lock_timeout de 2 s (DDS 4.16.2). Ninguna llamada HTTP debe ocurrir dentro. */
    public function atomic(callable $callback): mixed
    {
        return DB::transaction(function () use ($callback) {
            DB::statement("SET LOCAL lock_timeout = '".config('distribank.lock_timeout')."'");

            return $callback();
        });
    }

    /**
     * Bloquea las cuentas en orden ascendente de id (evita interbloqueos).
     *
     * @param  array<int,int>  $ids
     * @return Collection<int,Account> indexada por id
     */
    public function lockForUpdate(array $ids): Collection
    {
        return Account::query()
            ->whereIn('id', array_values(array_unique($ids)))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    public function compensationAccount(): Account
    {
        return Account::query()->where('type', Account::COMPENSACION)->firstOrFail();
    }

    /**
     * Débito y crédito por el mismo importe. Las cuentas deben venir bloqueadas (lockForUpdate)
     * y dentro de una transacción.
     */
    public function post(
        Transfer|InboundTransfer $ref,
        Account $debit,
        Account $credit,
        Money $amount,
        ?string $debitCounterparty,
        ?string $creditCounterparty,
        string $memo,
    ): void {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('LedgerService::post exige una transacción abierta.');
        }
        if (! $amount->isPositive()) {
            throw new LogicException('El importe debe ser positivo.');
        }

        $this->entry($ref, $debit, 'DEBITO', $amount, $debitCounterparty, $memo);
        $this->entry($ref, $credit, 'CREDITO', $amount, $creditCounterparty, $memo);
    }

    private function entry(Transfer|InboundTransfer $ref, Account $account, string $type, Money $amount, ?string $counterparty, string $memo): void
    {
        $new = $type === 'DEBITO' ? $account->money()->sub($amount) : $account->money()->add($amount);
        if ($account->isClient() && $new->isNegative()) {
            throw new InsufficientFundsException();
        }

        $account->balance = $new->amount;
        $account->save();

        LedgerEntry::create([
            'transfer_id' => $ref instanceof Transfer ? $ref->id : null,
            'inbound_transfer_id' => $ref instanceof InboundTransfer ? $ref->id : null,
            'account_id' => $account->id,
            'entry_type' => $type,
            'amount' => $amount->amount,
            'balance_after' => $new->amount,
            'counterparty' => $counterparty,
            'memo' => $memo,
        ]);

        DB::afterCommit(fn () => $this->notifier->balanceUpdated($account, $type, $amount, $counterparty, $memo));
    }
}
