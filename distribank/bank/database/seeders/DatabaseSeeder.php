<?php

namespace Database\Seeders;

use App\Domain\AccountCode;
use App\Models\Account;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Datos de prueba (DDS 4.14.3): CAPITAL, COMPENSACION, un auditor y 5 clientes con saldo por asientos desde CAPITAL. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (User::query()->exists()) {
            return;     // idempotente: no vuelve a sembrar al reiniciar
        }

        $bank = (string) config('distribank.bank_code');
        $suffix = $bank === '0001' ? 'bancoa' : 'bancob';
        $idPrefix = $bank === '0001' ? '17' : '18';
        $password = (string) env('SEED_PASSWORD', 'Distribank#2026');

        DB::transaction(function () use ($bank, $suffix, $idPrefix, $password) {
            $capital = $this->account($bank, null, Account::CAPITAL, Account::ACTIVA);
            $this->account($bank, null, Account::COMPENSACION, Account::ACTIVA);

            User::create([
                'name' => "Auditor {$suffix}", 'national_id' => '19'.str_pad($bank, 8, '0', STR_PAD_LEFT),
                'email' => "auditor@{$suffix}.test", 'password' => $password, 'role' => User::AUDITOR,
            ]);

            // $100, $500, $1 000, $0 y una cuenta BLOQUEADA (ERS 5.6 del plan de pruebas)
            $clients = [['100.00', Account::ACTIVA], ['500.00', Account::ACTIVA], ['1000.00', Account::ACTIVA], ['0.00', Account::ACTIVA], ['250.00', Account::BLOQUEADA]];
            foreach ($clients as $i => [$balance, $status]) {
                $n = $i + 1;
                $user = User::create([
                    'name' => "Cliente {$n} ".strtoupper(substr($suffix, 5)),
                    'national_id' => $idPrefix.str_pad((string) $n, 8, '0', STR_PAD_LEFT),
                    'email' => "cliente{$n}@{$suffix}.test",
                    'password' => $password,
                    'role' => User::CLIENTE,
                ]);
                $account = $this->account($bank, $user->id, Account::CLIENTE, $status);
                if (bccomp($balance, '0', 2) > 0) {
                    $this->fund($capital, $account, $balance);
                }
            }
        });
    }

    private function account(string $bank, ?int $userId, string $type, string $status): Account
    {
        return Account::create([
            'code' => AccountCode::make($bank, (int) DB::scalar("select nextval('account_number_seq')"))->value,
            'user_id' => $userId, 'type' => $type, 'balance' => '0.00', 'status' => $status,
        ]);
    }

    /** Saldo inicial por asientos (partida doble) desde la cuenta CAPITAL. */
    private function fund(Account $capital, Account $account, string $amount): void
    {
        $capital->balance = bcsub((string) $capital->balance, $amount, 2);
        $capital->save();
        $account->balance = bcadd((string) $account->balance, $amount, 2);
        $account->save();

        LedgerEntry::create(['account_id' => $capital->id, 'entry_type' => 'DEBITO', 'amount' => $amount, 'balance_after' => $capital->balance, 'counterparty' => $account->code, 'memo' => 'Saldo inicial']);
        LedgerEntry::create(['account_id' => $account->id, 'entry_type' => 'CREDITO', 'amount' => $amount, 'balance_after' => $account->balance, 'counterparty' => $capital->code, 'memo' => 'Saldo inicial']);
    }
}
