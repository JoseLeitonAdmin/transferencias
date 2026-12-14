<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** RF-08.2: saldo nuevo para el titular debitado y para el acreditado. */
class BalanceUpdated implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(
        public int $userId,
        public string $accountCode,
        public string $balance,
        public string $entryType,   // DEBITO | CREDITO
        public string $amount,
        public ?string $counterpart,
        public string $memo,
    ) {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('App.Models.User.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'BalanceUpdated';
    }
}
