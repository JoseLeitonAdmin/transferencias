<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SettlementCycle extends Model
{
    public const ABIERTO = 'ABIERTO';
    public const CERRADO = 'CERRADO';

    protected $guarded = [];

    protected $casts = ['business_date' => 'date:Y-m-d', 'closed_at' => 'datetime'];
}
