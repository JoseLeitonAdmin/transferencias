<?php

namespace Tests\Feature;

use App\Data\TransferRequestData;
use App\Domain\Exceptions\IdempotencyConflictException;
use App\Models\Account;
use App\Models\User;
use App\Services\TransferService;
use Database\Seeders\DatabaseSeeder;
use App\Domain\InboundStatus;
use App\Services\InboundCreditService;
use DistriBank\Iso20022\Dto\CreditTransfer;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TransferTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function req(User $u, string $from, string $to, string $amount, ?string $key = null): TransferRequestData
    {
        return new TransferRequestData($u, $from, $to, $amount, null, $key ?? (string) Str::uuid());
    }

    private function pair(): array
    {
        $u1 = User::where('email', 'cliente2@bancoa.test')->first();   // $500
        $u2 = User::where('email', 'cliente1@bancoa.test')->first();   // $100
        return [$u1, $u1->accounts()->first(), $u2->accounts()->first()];
    }

    public function test_intrabank_moves_money_atomically_and_idempotently(): void
    {
        [$u, $from, $to] = $this->pair();
        $key = (string) Str::uuid();
        $svc = app(TransferService::class);

        $r = $svc->transfer($this->req($u, $from->code, $to->code, '50.00', $key));
        $this->assertSame('COMPLETADA', $r->transfer->status->value);
        $again = $svc->transfer($this->req($u, $from->code, $to->code, '50.00', $key));
        $this->assertTrue($again->replayed);

        $this->assertSame('450.00', $from->fresh()->balance);
        $this->assertSame('150.00', $to->fresh()->balance);

        $this->expectException(IdempotencyConflictException::class);
        $svc->transfer($this->req($u, $from->code, $to->code, '51.00', $key));
    }

    public function test_rejections_do_not_change_balances(): void
    {
        [$u, $from, $to] = $this->pair();
        $svc = app(TransferService::class);
        foreach ([['0', 'MONTO_INVALIDO'], ['1.234', 'MONTO_INVALIDO'], ['10000.01', 'LIMITE_EXCEDIDO'], ['9000', 'FONDOS_INSUFICIENTES']] as [$amt, $reason]) {
            $r = $svc->transfer($this->req($u, $from->code, $to->code, $amt));
            $this->assertSame('RECHAZADA', $r->transfer->status->value);
            $this->assertSame($reason, $r->transfer->reason);
        }
        $same = $svc->transfer($this->req($u, $from->code, $from->code, '1'));
        $this->assertSame('MISMA_CUENTA', $same->transfer->reason);
        $this->assertSame('500.00', $from->fresh()->balance);
    }

    public function test_blocked_destination_is_rejected(): void
    {
        [$u, $from] = $this->pair();
        $blocked = Account::where('status', 'BLOQUEADA')->first();
        $r = app(TransferService::class)->transfer($this->req($u, $from->code, $blocked->code, '5'));
        $this->assertSame('CUENTA_DESTINO_BLOQUEADA', $r->transfer->reason);
    }

    public function test_ledger_is_append_only(): void
    {
        $this->expectException(\Illuminate\Database\QueryException::class);
        \DB::table('ledger_entries')->update(['memo' => 'x']);
    }

    public function test_incoming_transfer_stores_sender_name_and_description(): void
    {
        $destination = Account::where('type', Account::CLIENTE)->where('status', Account::ACTIVA)->first();

        $credit = new CreditTransfer(
            msgId: 'pacs008-test',
            createdAt: new DateTimeImmutable('2026-12-14T10:00:00Z'),
            instructionId: 'instruction-test',
            endToEndId: 'end-to-end-test',
            uetr: (string) Str::uuid(),
            amount: '25.00',
            currency: 'USD',
            settlementDate: '2026-12-14',
            instructingAgent: '0002',
            instructedAgent: '0001',
            debtorAgent: '0002',
            creditorAgent: '0001',
            debtorName: 'Usuario Envia',
            debtorAccount: 'EC00020000000003',
            creditorName: null,
            creditorAccount: $destination->code,
            remittance: 'Pago de prueba',
        );

        [, $inbound] = app(InboundCreditService::class)->receive($credit);

        $this->assertNotNull($inbound);
        $this->assertSame(InboundStatus::PENDIENTE, $inbound->status);
        $this->assertSame('Usuario Envia', $inbound->origin_name);
        $this->assertSame('Pago de prueba', $inbound->description);
    }
}
