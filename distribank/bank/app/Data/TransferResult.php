<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Transfer;

final readonly class TransferResult
{
    public function __construct(public Transfer $transfer, public bool $replayed = false)
    {
    }
}
