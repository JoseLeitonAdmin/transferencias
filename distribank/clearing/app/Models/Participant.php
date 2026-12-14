<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Participant extends Model
{
    public const ACTIVO = 'ACTIVO';

    protected $guarded = [];

    protected $hidden = ['secret'];

    public function isActive(): bool
    {
        return $this->status === self::ACTIVO;
    }
}
