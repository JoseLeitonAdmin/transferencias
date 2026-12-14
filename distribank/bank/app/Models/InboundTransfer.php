<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\InboundStatus;
use App\Domain\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InboundTransfer extends Model
{
    protected $guarded = [];

    protected $casts = ['status' => InboundStatus::class, 'amount' => 'string'];

    /** @return BelongsTo<Account, $this> */
    public function destination(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'destination_account_id');
    }

    public function money(): Money
    {
        return Money::fromDb($this->amount);
    }
}
