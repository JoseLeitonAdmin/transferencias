<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IsoMessage extends Model
{
    public const PENDIENTE = 'PENDIENTE';
    public const ENVIADO = 'ENVIADO';
    public const RECIBIDO = 'RECIBIDO';
    public const FALLIDO = 'FALLIDO';
    public const CANCELADO = 'CANCELADO';

    protected $guarded = [];

    protected $casts = ['next_attempt_at' => 'datetime'];
}
