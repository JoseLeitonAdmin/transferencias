<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** RF-08.1: cada transición de una transferencia o crédito entrante. */
class TransferStatusChanged implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(
        public int $userId,
        public string $kind,        // TRANSFER | INBOUND
        public string $id,
        public string $status,
        public ?string $reason,
        public string $amount,
        public ?string $counterpart,
        public string $at,
    ) {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('App.Models.User.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'TransferStatusChanged';
    }
}
