<?php

namespace Tests\Unit;

use DistriBank\Iso20022\Exceptions\InvalidIsoMessageException;
use DistriBank\Iso20022\Parsers\Pacs002Parser;
use DistriBank\Iso20022\Parsers\Pacs008Parser;
use PHPUnit\Framework\TestCase;

/** Plan de pruebas 5.6: fixtures ISO 20022 contra los XSD oficiales (TC-18, TC-19). */
class IsoFixturesTest extends TestCase
{
    private function fx(string $name): string
    {
        return file_get_contents(__DIR__.'/../Fixtures/iso/'.$name.'.xml');
    }

    public function test_valid_pacs008_matches_official_xsd_and_content(): void
    {
        $ct = (new Pacs008Parser())->parse($this->fx('pacs008_valido'));
        $this->assertSame('EFIXTURE0000000000000000001', $ct->endToEndId);
        $this->assertSame('USD', $ct->currency);
        $this->assertSame('0001', $ct->debtorAgent);
        $this->assertSame('0002', $ct->creditorAgent);
    }

    public function test_business_rule_fixtures_are_schema_valid(): void
    {
        // EUR y 10 000.01 cumplen el XSD; la cámara/banco los rechazan por regla de negocio (AM03/AM02).
        $this->assertSame('EUR', (new Pacs008Parser())->parse($this->fx('pacs008_moneda_eur'))->currency);
        $this->assertSame('10000.01', (new Pacs008Parser())->parse($this->fx('pacs008_monto_10000_01'))->amount);
    }

    public function test_invalid_fixtures_are_rejected_with_ff01(): void
    {
        foreach (['pacs008_sin_endtoendid', 'pacs008_xxe'] as $name) {
            try {
                (new Pacs008Parser())->parse($this->fx($name));
                $this->fail("$name debió rechazarse");
            } catch (InvalidIsoMessageException $e) {
                $this->assertSame('FF01', $e->reasonCode());
            }
        }
    }

    public function test_pacs002_fixtures(): void
    {
        $p = new Pacs002Parser();
        $this->assertTrue($p->parse($this->fx('pacs002_acsc'))->status->isSettled());
        $this->assertSame('AC01', $p->parse($this->fx('pacs002_rjct_ac01'))->status->reason);
        $this->assertSame('AB08', $p->parse($this->fx('pacs002_rjct_ab08'))->status->reason);
    }
}
