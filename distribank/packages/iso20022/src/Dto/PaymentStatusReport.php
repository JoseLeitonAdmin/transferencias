<?php

declare(strict_types=1);

namespace DistriBank\Iso20022\Dto;

use DateTimeImmutable;

/** DTO del pacs.002.001.16 de DistriBank. */
final readonly class PaymentStatusReport
{
    public function __construct(
        public string $msgId,
        public DateTimeImmutable $createdAt,
        public string $originalMsgId,
        public string $originalMsgNameId,
        public string $originalInstructionId,
        public string $endToEndId,
        public string $uetr,
        public IsoStatus $status,
        public ?string $instructingAgent = null,
        public ?string $instructedAgent = null,
    ) {
    }
}
