<?php

declare(strict_types=1);

namespace App\Validation\Rules;

use App\Domain\Exceptions\PaymentRejectedException;
use App\Validation\ValidationContext;
use App\Validation\ValidationRule;

/** AM03: la moneda debe ser USD. */
class CurrencyRule extends ValidationRule
{
    protected function check(ValidationContext $c): void
    {
        if ($c->transfer->currency !== 'USD') {
            throw new PaymentRejectedException('AM03', 'Moneda no admitida: '.$c->transfer->currency);
        }
    }
}
