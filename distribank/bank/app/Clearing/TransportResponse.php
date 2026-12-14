<?php

declare(strict_types=1);

namespace App\Clearing;

final readonly class TransportResponse
{
    public function __construct(public int $status, public string $body, public int $elapsedMs)
    {
    }

    public function isXml(): bool
    {
        return str_starts_with(ltrim($this->body), '<');
    }
}
