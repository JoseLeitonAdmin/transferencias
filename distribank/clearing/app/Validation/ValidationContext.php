<?php

declare(strict_types=1);

namespace App\Validation;

use App\Models\Participant;
use DistriBank\Iso20022\Dto\CreditTransfer;

/** Datos que viajan por la cadena de validación. */
final class ValidationContext
{
    public ?CreditTransfer $transfer = null;

    public ?Participant $creditor = null;

    public function __construct(public readonly string $xml, public readonly Participant $sender)
    {
    }
}
