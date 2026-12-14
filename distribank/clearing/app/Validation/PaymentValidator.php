<?php

declare(strict_types=1);

namespace App\Validation;

use App\Validation\Rules\AmountRule;
use App\Validation\Rules\CurrencyRule;
use App\Validation\Rules\DuplicateRule;
use App\Validation\Rules\ParticipantRule;
use App\Validation\Rules\SenderRule;
use App\Validation\Rules\XsdRule;

/**
 * Arma la cadena XSD → emisor → duplicado → participante → moneda → monto.
 * Una nueva regla es un nuevo eslabón (principio abierto/cerrado).
 */
class PaymentValidator
{
    private readonly ValidationRule $first;

    public function __construct(XsdRule $xsd, SenderRule $sender, DuplicateRule $duplicate, ParticipantRule $participant, CurrencyRule $currency, AmountRule $amount)
    {
        $this->first = $xsd;
        $xsd->setNext($sender)->setNext($duplicate)->setNext($participant)->setNext($currency)->setNext($amount);
    }

    /** @throws \App\Domain\Exceptions\PaymentRejectedException|\App\Domain\Exceptions\DuplicatePaymentException|\App\Domain\Exceptions\SenderMismatchException */
    public function validate(ValidationContext $context): void
    {
        $this->first->handle($context);
    }
}
