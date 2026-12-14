<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Money;
use App\Domain\TransferStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transfer extends Model
{
    use HasUuids;

    public const INTRABANCARIA = 'INTRABANCARIA';
    public const INTERBANCARIA = 'INTERBANCARIA';

    protected $guarded = [];

    protected $casts = ['status' => TransferStatus::class, 'amount' => 'string'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function origin(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'origin_account_id');
    }

    /** @return HasMany<IsoMessage, $this> */
    public function isoMessages(): HasMany
    {
        return $this->hasMany(IsoMessage::class);
    }

    public function money(): Money
    {
        return Money::fromDb($this->amount);
    }

    public function isInterbank(): bool
    {
        return $this->type === self::INTERBANCARIA;
    }
}
