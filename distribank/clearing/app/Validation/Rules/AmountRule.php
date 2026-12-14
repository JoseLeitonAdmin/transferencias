<?php

declare(strict_types=1);

namespace App\Validation\Rules;

use App\Domain\Exceptions\PaymentRejectedException;
use App\Validation\ValidationContext;
use App\Validation\ValidationRule;

/** AM02: monto entre $0.01 y $10 000.00 con 2 decimales. */
class AmountRule extends ValidationRule
{
    protected function check(ValidationContext $c): void
    {
        $amount = $c->transfer->amount;
        if (preg_match('/^\d{1,16}(\.\d{1,2})?$/', $amount) !== 1
            || bccomp($amount, (string) config('distribank.limits.min_amount'), 2) < 0
            || bccomp($amount, (string) config('distribank.limits.max_amount'), 2) > 0) {
            throw new PaymentRejectedException('AM02', 'Monto fuera de rango: '.$amount);
        }
    }
}
