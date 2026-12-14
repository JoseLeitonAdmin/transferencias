<?php

declare(strict_types=1);

namespace DistriBank\Iso20022\Parsers;

use DateTimeImmutable;
use DistriBank\Iso20022\Builders\Pacs002Builder;
use DistriBank\Iso20022\Dto\IsoStatus;
use DistriBank\Iso20022\Dto\PaymentStatusReport;
use DistriBank\Iso20022\Exceptions\InvalidIsoMessageException;
use DistriBank\Iso20022\IsoXmlValidator;
use DOMXPath;
use InvalidArgumentException;

/** Valida contra el XSD y convierte un pacs.002 en PaymentStatusReport. */
final class Pacs002Parser
{
    public function __construct(private readonly IsoXmlValidator $validator = new IsoXmlValidator())
    {
    }

    public function parse(string $xml): PaymentStatusReport
    {
        $dom = $this->validator->validate($xml, IsoXmlValidator::PACS_002);
        $x = new DOMXPath($dom);
        $x->registerNamespace('d', Pacs002Builder::NS);
        $v = static fn (string $path): ?string => ($n = $x->query('//d:'.str_replace('/', '/d:', $path))->item(0)) ? trim($n->textContent) : null;

        try {
            $status = new IsoStatus((string) $v('TxInfAndSts/TxSts'), $v('TxInfAndSts/StsRsnInf/Rsn/Cd'));
        } catch (InvalidArgumentException $e) {
            throw new InvalidIsoMessageException($e->getMessage());
        }

        $e2e = (string) $v('TxInfAndSts/OrgnlEndToEndId');

        return new PaymentStatusReport(
            msgId: (string) $v('GrpHdr/MsgId'),
            createdAt: new DateTimeImmutable((string) $v('GrpHdr/CreDtTm')),
            originalMsgId: (string) $v('OrgnlGrpInfAndSts/OrgnlMsgId'),
            originalMsgNameId: (string) $v('OrgnlGrpInfAndSts/OrgnlMsgNmId'),
            originalInstructionId: $v('TxInfAndSts/OrgnlInstrId') ?? $e2e,
            endToEndId: $e2e,
            uetr: (string) $v('TxInfAndSts/OrgnlUETR'),
            status: $status,
            instructingAgent: $v('TxInfAndSts/InstgAgt/FinInstnId/ClrSysMmbId/MmbId'),
            instructedAgent: $v('TxInfAndSts/InstdAgt/FinInstnId/ClrSysMmbId/MmbId'),
        );
    }
}
