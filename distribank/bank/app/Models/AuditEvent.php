<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Evento de auditoría inmutable (solo inserción; trigger en PostgreSQL). */
class AuditEvent extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['detail' => 'array', 'created_at' => 'datetime:Y-m-d H:i:s.u'];
}
