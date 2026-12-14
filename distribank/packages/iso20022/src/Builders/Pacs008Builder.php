<?php

declare(strict_types=1);

namespace DistriBank\Iso20022\Builders;

use DateTimeImmutable;
use DateTimeZone;
use DistriBank\Iso20022\Dto\CreditTransfer;
use DOMDocument;
use DOMElement;
use LogicException;

/** Builder del pacs.008.001.14 (FIToFICustomerCreditTransfer). */
final class Pacs008Builder
{
    public const MESSAGE_ID = 'pacs.008.001.14';
    public const NS = 'urn:iso:std:iso:20022:tech:xsd:pacs.008.001.14';

    /** @var array<string, mixed> */
    private array $data = [
        'currency' => 'USD',
        'clearingSystem' => 'DCL',
    ];

    public static function fromCreditTransfer(CreditTransfer $t): self
    {
        return (new self())
            ->messageId($t->msgId)
            ->createdAt($t->createdAt)
            ->instructionId($t->instructionId)
            ->endToEndId($t->endToEndId)
            ->uetr($t->uetr)
            ->amount($t->amount, $t->currency)
            ->settlementDate($t->settlementDate)
            ->agents($t->instructingAgent, $t->instructedAgent, $t->debtorAgent, $t->creditorAgent)
            ->debtor($t->debtorName, $t->debtorAccount)
            ->creditor($t->creditorName, $t->creditorAccount)
            ->remittance($t->remittance);
    }

    public function messageId(string $id): self
    {
        $this->data['msgId'] = $id;

        return $this;
    }

    public function createdAt(DateTimeImmutable $at): self
    {
        $this->data['createdAt'] = $at;

        return $this;
    }

    public function instructionId(string $id): self
    {
        $this->data['instrId'] = $id;

        return $this;
    }

    public function endToEndId(string $id): self
    {
        $this->data['e2e'] = $id;

        return $this;
    }

    public function uetr(string $uetr): self
    {
        $this->data['uetr'] = $uetr;

        return $this;
    }

    /** @param numeric-string $amount con 2 decimales */
    public function amount(string $amount, string $currency = 'USD'): self
    {
        $this->data['amount'] = $amount;
        $this->data['currency'] = $currency;

        return $this;
    }

    public function settlementDate(string $date): self
    {
        $this->data['settlementDate'] = $date;

        return $this;
    }

    public function agents(string $instructing, string $instructed, string $debtorAgent, string $creditorAgent): self
    {
        $this->data += compact('instructing', 'instructed', 'debtorAgent', 'creditorAgent');

        return $this;
    }

    public function debtor(string $name, string $account): self
    {
        $this->data['debtorName'] = $name;
        $this->data['debtorAccount'] = $account;

        return $this;
    }

    public function creditor(?string $name, string $account): self
    {
        $this->data['creditorName'] = $name;
        $this->data['creditorAccount'] = $account;

        return $this;
    }

    public function remittance(?string $text): self
    {
        $this->data['remittance'] = $text;

        return $this;
    }

    public function build(): string
    {
        foreach (['msgId', 'e2e', 'uetr', 'amount', 'instructing', 'instructed', 'debtorName', 'debtorAccount', 'creditorAccount'] as $k) {
            if (! isset($this->data[$k])) {
                throw new LogicException("Pacs008Builder: falta {$k}.");
            }
        }

        $d = $this->data;
        $createdAt = ($d['createdAt'] ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('UTC'));

        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = false;
        $root = $dom->createElementNS(self::NS, 'Document');
        $dom->appendChild($root);
        $msg = $this->el($dom, $root, 'FIToFICstmrCdtTrf');

        $hdr = $this->el($dom, $msg, 'GrpHdr');
        $this->el($dom, $hdr, 'MsgId', $d['msgId']);
        $this->el($dom, $hdr, 'CreDtTm', $createdAt->format('Y-m-d\TH:i:s\Z'));
        $this->el($dom, $hdr, 'NbOfTxs', '1');
        $stl = $this->el($dom, $hdr, 'SttlmInf');
        $this->el($dom, $stl, 'SttlmMtd', 'CLRG');
        $clr = $this->el($dom, $stl, 'ClrSys');
        $this->el($dom, $clr, 'Prtry', $d['clearingSystem']);

        $tx = $this->el($dom, $msg, 'CdtTrfTxInf');
        $pmt = $this->el($dom, $tx, 'PmtId');
        $this->el($dom, $pmt, 'InstrId', $d['instrId'] ?? $d['e2e']);
        $this->el($dom, $pmt, 'EndToEndId', $d['e2e']);
        $this->el($dom, $pmt, 'UETR', $d['uetr']);
        $amt = $this->el($dom, $tx, 'IntrBkSttlmAmt', $d['amount']);
        $amt->setAttribute('Ccy', $d['currency']);
        $this->el($dom, $tx, 'IntrBkSttlmDt', $d['settlementDate'] ?? $createdAt->format('Y-m-d'));
        $this->el($dom, $tx, 'ChrgBr', 'SLEV');
        $this->agent($dom, $tx, 'InstgAgt', $d['instructing']);
        $this->agent($dom, $tx, 'InstdAgt', $d['instructed']);
        $this->party($dom, $tx, 'Dbtr', $d['debtorName']);
        $this->account($dom, $tx, 'DbtrAcct', $d['debtorAccount']);
        $this->agent($dom, $tx, 'DbtrAgt', $d['debtorAgent'] ?? $d['instructing']);
        $this->agent($dom, $tx, 'CdtrAgt', $d['creditorAgent'] ?? $d['instructed']);
        $this->party($dom, $tx, 'Cdtr', $d['creditorName'] ?? null);
        $this->account($dom, $tx, 'CdtrAcct', $d['creditorAccount']);
        if (($d['remittance'] ?? '') !== '') {
            $rmt = $this->el($dom, $tx, 'RmtInf');
            $this->el($dom, $rmt, 'Ustrd', mb_substr((string) $d['remittance'], 0, 140));
        }

        return $dom->saveXML();
    }

    private function el(DOMDocument $dom, DOMElement $parent, string $name, ?string $text = null): DOMElement
    {
        $e = $dom->createElementNS(self::NS, $name);
        if ($text !== null) {
            $e->appendChild($dom->createTextNode($text));
        }
        $parent->appendChild($e);

        return $e;
    }

    private function agent(DOMDocument $dom, DOMElement $parent, string $name, string $code): void
    {
        $a = $this->el($dom, $parent, $name);
        $f = $this->el($dom, $a, 'FinInstnId');
        $c = $this->el($dom, $f, 'ClrSysMmbId');
        $this->el($dom, $c, 'MmbId', $code);
    }

    private function party(DOMDocument $dom, DOMElement $parent, string $name, ?string $nm): void
    {
        $p = $this->el($dom, $parent, $name);
        if ($nm !== null && $nm !== '') {
            $this->el($dom, $p, 'Nm', mb_substr($nm, 0, 140));
        }
    }

    private function account(DOMDocument $dom, DOMElement $parent, string $name, string $id): void
    {
        $a = $this->el($dom, $parent, $name);
        $i = $this->el($dom, $a, 'Id');
        $o = $this->el($dom, $i, 'Othr');
        $this->el($dom, $o, 'Id', $id);
    }
}
