<?php

declare(strict_types=1);

namespace App\Validation\Rules;

use App\Domain\Exceptions\SenderMismatchException;
use App\Validation\ValidationContext;
use App\Validation\ValidationRule;

/** RF-06.1: InstgAgt debe coincidir con el emisor del token (si no, 403). */
class SenderRule extends ValidationRule
{
    protected function check(ValidationContext $c): void
    {
        if ($c->transfer->instructingAgent !== $c->sender->code || $c->transfer->debtorAgent !== $c->sender->code) {
            throw new SenderMismatchException('InstgAgt no coincide con el emisor del token.');
        }
    }
}
