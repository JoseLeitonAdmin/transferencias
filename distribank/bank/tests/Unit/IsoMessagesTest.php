<?php

namespace Tests\Unit;

use DistriBank\Iso20022\Builders\Pacs008Builder;
use DistriBank\Iso20022\Exceptions\InvalidIsoMessageException;
use DistriBank\Iso20022\Parsers\Pacs008Parser;
use PHPUnit\Framework\TestCase;

class IsoMessagesTest extends TestCase
{
    private function xml(string $amount = '10.00', string $ccy = 'USD'): string
    {
        return (new Pacs008Builder())->messageId('M1')->endToEndId('E1')
            ->uetr('3f2b8c1e-5a4d-4e6f-8a9b-1c2d3e4f5a6b')->amount($amount, $ccy)
            ->agents('0001', 'DCL', '0001', '0002')->debtor('Ana', 'EC00010000000003')
            ->creditor(null, 'EC00020000000003')->build();
    }

    public function test_valid_message_round_trips(): void
    {
        $ct = (new Pacs008Parser())->parse($this->xml());
        $this->assertSame('10.00', $ct->amount);
        $this->assertSame('0002', $ct->creditorAgent);
    }

    public function test_missing_element_and_xxe_are_rejected(): void
    {
        $this->expectException(InvalidIsoMessageException::class);
        (new Pacs008Parser())->parse(str_replace('<EndToEndId>E1</EndToEndId>', '', $this->xml()));
    }

    public function test_xxe_is_rejected(): void
    {
        $this->expectException(InvalidIsoMessageException::class);
        (new Pacs008Parser())->parse('<!DOCTYPE x [<!ENTITY a SYSTEM "file:///etc/passwd">]><Document/>');
    }
}
