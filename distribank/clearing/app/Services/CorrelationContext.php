<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Str;

/** Correlation-ID de la operación en curso (RF-09.1); singleton por petición o comando. */
final class CorrelationContext
{
    private ?string $id = null;

    public function id(): string
    {
        return $this->id ??= (string) Str::uuid();
    }

    public function set(string $id): void
    {
        $this->id = $id;
    }

    public function has(): bool
    {
        return $this->id !== null;
    }
}
