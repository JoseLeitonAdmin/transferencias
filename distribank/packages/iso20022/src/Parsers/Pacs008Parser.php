<?php

declare(strict_types=1);

namespace DistriBank\Iso20022\Parsers;

use DateTimeImmutable;
use DistriBank\Iso20022\Builders\Pacs008Builder;
use DistriBank\Iso20022\Dto\CreditTransfer;
use DistriBank\Iso20022\IsoXmlValidator;
use DOMXPath;

/** Valida contra el XSD y convierte un pacs.008 en CreditTransfer. */
final class Pacs008Parser
{
    public function __construct(private readonly IsoXmlValidator $validator = new IsoXmlValidator())
    {
    }

    public function parse(string $xml): CreditTransfer
    {
        $dom = $this->validator->validate($xml, IsoXmlValidator::PACS_008);
        $x = new DOMXPath($dom);
        $x->registerNamespace('d', Pacs008Builder::NS);
        $v = static fn (string $path): ?string => ($n = $x->query('//d:'.str_replace('/', '/d:', $path))->item(0)) ? trim($n->textContent) : null;

        $tx = 'CdtTrfTxInf/';
        $e2e = (string) $v($tx.'PmtId/EndToEndId');

        return new CreditTransfer(
            msgId: (string) $v('GrpHdr/MsgId'),
            createdAt: new DateTimeImmutable((string) $v('GrpHdr/CreDtTm')),
            instructionId: $v($tx.'PmtId/InstrId') ?? $e2e,
            endToEndId: $e2e,
            uetr: (string) $v($tx.'PmtId/UETR'),
            amount: (string) $v($tx.'IntrBkSttlmAmt'),
            currency: (string) $x->query('//d:CdtTrfTxInf/d:IntrBkSttlmAmt/@Ccy')->item(0)?->nodeValue,
            settlementDate: (string) $v($tx.'IntrBkSttlmDt'),
            instructingAgent: (string) $v($tx.'InstgAgt/FinInstnId/ClrSysMmbId/MmbId'),
            instructedAgent: (string) $v($tx.'InstdAgt/FinInstnId/ClrSysMmbId/MmbId'),
            debtorAgent: (string) $v($tx.'DbtrAgt/FinInstnId/ClrSysMmbId/MmbId'),
            creditorAgent: (string) $v($tx.'CdtrAgt/FinInstnId/ClrSysMmbId/MmbId'),
            debtorName: (string) $v($tx.'Dbtr/Nm'),
            debtorAccount: (string) $v($tx.'DbtrAcct/Id/Othr/Id'),
            creditorName: $v($tx.'Cdtr/Nm'),
            creditorAccount: (string) $v($tx.'CdtrAcct/Id/Othr/Id'),
            remittance: $v($tx.'RmtInf/Ustrd'),
        );
    }
}
