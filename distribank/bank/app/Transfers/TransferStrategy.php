<?php

declare(strict_types=1);

namespace App\Transfers;

use App\Data\TransferResult;
use App\Domain\AccountCode;
use App\Models\Transfer;

interface TransferStrategy
{
    public function supports(AccountCode $destination): bool;

    public function execute(Transfer $transfer): TransferResult;
}
