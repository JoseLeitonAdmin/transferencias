<?php

declare(strict_types=1);

namespace DistriBank\Iso20022\Dto;

use DateTimeImmutable;

/** DTO del pacs.008.001.14 de DistriBank (una transacción por mensaje, NbOfTxs = 1). */
final readonly class CreditTransfer
{
    public function __construct(
        public string $msgId,
        public DateTimeImmutable $createdAt,
        public string $instructionId,
        public string $endToEndId,
        public string $uetr,
        public string $amount,
        public string $currency,
        public string $settlementDate,
        public string $instructingAgent,
        public string $instructedAgent,
        public string $debtorAgent,
        public string $creditorAgent,
        public string $debtorName,
        public string $debtorAccount,
        public ?string $creditorName,
        public string $creditorAccount,
        public ?string $remittance = null,
    ) {
    }

    /** Hash del contenido de negocio (sin MsgId ni fecha de creación) para idempotencia. */
    public function contentHash(): string
    {
        return hash('sha256', implode('|', [
            $this->endToEndId, $this->uetr, $this->amount, $this->currency,
            $this->debtorAgent, $this->creditorAgent, $this->debtorAccount,
            $this->creditorAccount, (string) $this->remittance,
        ]));
    }
}
