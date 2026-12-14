<?php

declare(strict_types=1);

namespace DistriBank\Iso20022\Exceptions;

use RuntimeException;

/** XML que incumple el XSD o la política de seguridad; se informa con el motivo ISO FF01. */
final class InvalidIsoMessageException extends RuntimeException
{
    public const REASON_CODE = 'FF01';

    /** @param list<string> $errors */
    public function __construct(string $message, public readonly array $errors = [])
    {
        parent::__construct($message);
    }

    public function reasonCode(): string
    {
        return self::REASON_CODE;
    }
}
