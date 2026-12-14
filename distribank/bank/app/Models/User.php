<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    public const CLIENTE = 'CLIENTE';
    public const AUDITOR = 'AUDITOR';

    protected $fillable = ['name', 'national_id', 'email', 'password', 'role'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
            'password' => 'hashed',
            'locked_until' => 'datetime',
            'failed_attempts' => 'integer',
        ];

    /** @return HasMany<Account, $this> */
    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    public function isClient(): bool
    {
        return $this->role === self::CLIENTE;
    }

    public function isAuditor(): bool
    {
        return $this->role === self::AUDITOR;
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    /** Scopes del JWT según el rol (RF-01.3). */
    public function scopes(): array
    {
        return match ($this->role) {
            self::CLIENTE => ['accounts:read', 'transfers:write'],
            self::AUDITOR => ['audit:read'],
            default => [],
        };
    }
}
