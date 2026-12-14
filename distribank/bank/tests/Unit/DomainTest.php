<?php

namespace Tests\Unit;

use App\Domain\AccountCode;
use App\Domain\Exceptions\InvalidAmountException;
use App\Domain\InboundStatus;
use App\Domain\Money;
use App\Domain\TransferStatus;
use PHPUnit\Framework\TestCase;

class DomainTest extends TestCase
{
    public function test_money_is_exact_and_rejects_bad_input(): void
    {
        $this->assertSame('0.30', Money::parse('0.10')->add(Money::parse('0.20'))->amount);
        foreach (['1.005', '-1', 'abc', '', '1e3'] as $bad) {
            try {
                Money::parse($bad);
                $this->fail("debió rechazar {$bad}");
            } catch (InvalidAmountException) {
                $this->assertTrue(true);
            }
        }
        $this->assertFalse(Money::parse('0')->isPositive());
    }

    public function test_account_code_routing(): void
    {
        $code = AccountCode::from('ec00020000000123');
        $this->assertSame('0002', $code->bankCode());
        $this->assertFalse(AccountCode::isValid('XX123'));
    }

    public function test_transfer_state_machine(): void
    {
        $this->assertTrue(TransferStatus::PENDIENTE->canTransitionTo(TransferStatus::RETENIDA));
        $this->assertTrue(TransferStatus::RETENIDA->canTransitionTo(TransferStatus::EN_VERIFICACION));
        $this->assertFalse(TransferStatus::COMPLETADA->canTransitionTo(TransferStatus::REVERTIDA));
        $this->assertTrue(TransferStatus::REVERTIDA->isFinal());
        $this->assertFalse(InboundStatus::ACREDITADA->canTransitionTo(InboundStatus::ANULADA));
    }
}
