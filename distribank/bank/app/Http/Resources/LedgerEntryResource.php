<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LedgerEntryResource extends JsonResource
{
    /** @return array<string,mixed> */
    public function toArray(Request $request): array
    {
        $e = $this->resource;
        $status = $e->transfer?->status->value ?? $e->inbound?->status->value;
        $senderName = $e->inbound?->origin_name ?? $e->transfer?->user?->name;
        $description = $e->inbound?->description ?? $e->transfer?->description;

        return [
            'id' => $e->id,
            'date' => $e->created_at->toIso8601String(),
            'type' => $e->entry_type,
            'amount' => (string) $e->amount,
            'balance_after' => (string) $e->balance_after,
            'counterparty' => $e->counterparty,
            'memo' => $e->memo,
            'sender_name' => $senderName,
            'description' => $description,
            'transfer_id' => $e->transfer_id,
            'transfer_status' => $status,
        ];
    }
}
