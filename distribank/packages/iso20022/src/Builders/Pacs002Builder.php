<?php

declare(strict_types=1);

namespace DistriBank\Iso20022\Builders;

use DateTimeImmutable;
use DateTimeZone;
use DistriBank\Iso20022\Dto\PaymentStatusReport;
use DOMDocument;
use DOMElement;

/** Builder del pacs.002.001.16 (FIToFIPaymentStatusReport). */
final class Pacs002Builder
{
    public const NS = 'urn:iso:std:iso:20022:tech:xsd:pacs.002.001.16';

    public static function build(PaymentStatusReport $r): string
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $root = $dom->createElementNS(self::NS, 'Document');
        $dom->appendChild($root);
        $msg = self::el($dom, $root, 'FIToFIPmtStsRpt');

        $hdr = self::el($dom, $msg, 'GrpHdr');
        self::el($dom, $hdr, 'MsgId', $r->msgId);
        self::el($dom, $hdr, 'CreDtTm', $r->createdAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'));

        $org = self::el($dom, $msg, 'OrgnlGrpInfAndSts');
        self::el($dom, $org, 'OrgnlMsgId', $r->originalMsgId);
        self::el($dom, $org, 'OrgnlMsgNmId', $r->originalMsgNameId);

        $tx = self::el($dom, $msg, 'TxInfAndSts');
        self::el($dom, $tx, 'OrgnlInstrId', $r->originalInstructionId);
        self::el($dom, $tx, 'OrgnlEndToEndId', $r->endToEndId);
        self::el($dom, $tx, 'OrgnlUETR', $r->uetr);
        self::el($dom, $tx, 'TxSts', $r->status->code);
        if ($r->status->reason !== null) {
            $inf = self::el($dom, $tx, 'StsRsnInf');
            $rsn = self::el($dom, $inf, 'Rsn');
            self::el($dom, $rsn, 'Cd', $r->status->reason);
        }
        foreach (['InstgAgt' => $r->instructingAgent, 'InstdAgt' => $r->instructedAgent] as $name => $code) {
            if ($code === null) {
                continue;
            }
            $a = self::el($dom, $tx, $name);
            $f = self::el($dom, $a, 'FinInstnId');
            $c = self::el($dom, $f, 'ClrSysMmbId');
            self::el($dom, $c, 'MmbId', $code);
        }

        return $dom->saveXML();
    }

    public static function newMsgId(): string
    {
        return 'M'.bin2hex(random_bytes(16)); // 33 caracteres (máx. 35)
    }

    public static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    private static function el(DOMDocument $dom, DOMElement $parent, string $name, ?string $text = null): DOMElement
    {
        $e = $dom->createElementNS(self::NS, $name);
        if ($text !== null) {
            $e->appendChild($dom->createTextNode($text));
        }
        $parent->appendChild($e);

        return $e;
    }
}
