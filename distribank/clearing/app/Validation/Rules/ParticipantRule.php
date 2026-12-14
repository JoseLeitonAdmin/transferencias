<?php

declare(strict_types=1);

namespace App\Validation\Rules;

use App\Domain\Exceptions\PaymentRejectedException;
use App\Models\Participant;
use App\Validation\ValidationContext;
use App\Validation\ValidationRule;

/** RC01: el banco beneficiario debe ser un participante activo. */
class ParticipantRule extends ValidationRule
{
    protected function check(ValidationContext $c): void
    {
        $creditor = Participant::query()->where('code', $c->transfer->creditorAgent)->first();
        if ($creditor === null || ! $creditor->isActive() || $creditor->id === $c->sender->id) {
            throw new PaymentRejectedException('RC01', 'Banco beneficiario no es participante.');
        }
        $c->creditor = $creditor;
    }
}
