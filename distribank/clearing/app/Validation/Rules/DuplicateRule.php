<?php

declare(strict_types=1);

namespace App\Validation\Rules;

use App\Domain\Exceptions\DuplicatePaymentException;
use App\Domain\Exceptions\PaymentRejectedException;
use App\Models\Payment;
use App\Validation\ValidationContext;
use App\Validation\ValidationRule;

/** AM05: MsgId o EndToEndId ya recibido con otro contenido. Con el mismo contenido: repetición idempotente. */
class DuplicateRule extends ValidationRule
{
    protected function check(ValidationContext $c): void
    {
        $t = $c->transfer;
        $existing = Payment::query()
            ->where('debtor_participant_id', $c->sender->id)
            ->where(fn ($q) => $q->where('uetr', $t->uetr)->orWhere('msg_id', $t->msgId)->orWhere('end_to_end_id', $t->endToEndId))
            ->orderBy('id')->first();
        if ($existing === null) {
            return;
        }
        if (hash_equals($existing->payload_hash, $t->contentHash())) {
            throw new DuplicatePaymentException($existing);
        }

        throw new PaymentRejectedException('AM05', 'Identificador repetido con otro contenido.');
    }
}
