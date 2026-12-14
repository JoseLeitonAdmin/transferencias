<?php

declare(strict_types=1);

namespace DistriBank\Iso20022\Dto;

use InvalidArgumentException;

/** Objeto de valor: estado de transacción ISO 20022 (TxSts) y su motivo (StsRsnInf/Rsn/Cd). */
final readonly class IsoStatus
{
    public const ACCP = 'ACCP';
    public const ACSC = 'ACSC';
    public const RJCT = 'RJCT';
    public const PDNG = 'PDNG';

    public const STATUSES = [self::ACCP, self::ACSC, self::RJCT, self::PDNG];

    public const REASONS = ['AC01', 'AC04', 'AC06', 'AM02', 'AM03', 'AM05', 'FF01', 'RC01', 'AB05', 'AB08'];

    public function __construct(public string $code, public ?string $reason = null)
    {
        if (! in_array($code, self::STATUSES, true)) {
            throw new InvalidArgumentException("Estado ISO no admitido: {$code}");
        }
        if ($code === self::RJCT && ($reason === null || ! in_array($reason, self::REASONS, true))) {
            throw new InvalidArgumentException('RJCT exige un motivo admitido: '.($reason ?? 'ninguno'));
        }
        if ($code !== self::RJCT && $reason !== null) {
            throw new InvalidArgumentException('Solo RJCT lleva motivo.');
        }
    }

    public static function accepted(): self
    {
        return new self(self::ACCP);
    }

    public static function settled(): self
    {
        return new self(self::ACSC);
    }

    public static function pending(): self
    {
        return new self(self::PDNG);
    }

    public static function rejected(string $reason): self
    {
        return new self(self::RJCT, $reason);
    }

    public function isRejected(): bool
    {
        return $this->code === self::RJCT;
    }

    public function isSettled(): bool
    {
        return $this->code === self::ACSC;
    }

    public function isAccepted(): bool
    {
        return $this->code === self::ACCP;
    }

    public function isPending(): bool
    {
        return $this->code === self::PDNG;
    }
}
