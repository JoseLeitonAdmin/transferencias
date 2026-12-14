<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    public const CLIENTE = 'CLIENTE';
    public const COMPENSACION = 'COMPENSACION';
    public const CAPITAL = 'CAPITAL';

    public const ACTIVA = 'ACTIVA';
    public const BLOQUEADA = 'BLOQUEADA';

    protected $guarded = [];

    protected $casts = ['balance' => 'string'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<LedgerEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    public function money(): Money
    {
        return Money::fromDb($this->balance);
    }

    public function isClient(): bool
    {
        return $this->type === self::CLIENTE;
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVA;
    }
}
