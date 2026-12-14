<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\User;

/** DTO validado entre las capas web/API y TransferService. */
final readonly class TransferRequestData
{
    public function __construct(
        public User $user,
        public string $originCode,
        public string $destinationCode,
        public string $amount,
        public ?string $description,
        public string $idempotencyKey,
    ) {
    }

    /** Hash del contenido: ante la misma clave distingue reenvío (mismo hash) de conflicto (otro hash). */
    public function contentHash(): string
    {
        return hash('sha256', json_encode([
            strtoupper(trim($this->originCode)),
            strtoupper(trim($this->destinationCode)),
            trim($this->amount),
            trim((string) $this->description),
        ], JSON_THROW_ON_ERROR));
    }
}
