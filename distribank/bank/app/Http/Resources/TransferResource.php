<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Comprobante de la transferencia. */
class TransferResource extends JsonResource
{
    /** @return array<string,mixed> */
    public function toArray(Request $request): array
    {
        $t = $this->resource;

        return [
            'id' => $t->id,
            'type' => $t->type,
            'status' => $t->status->value,
            'reason' => $t->reason,
            'amount' => $t->requested_amount !== null && $t->status->value === 'RECHAZADA' ? $t->requested_amount : (string) $t->amount,
            'currency' => 'USD',
            'origin_account' => $t->origin->code,
            'destination_account' => $t->destination_code,
            'description' => $t->description,
            'end_to_end_id' => $t->end_to_end_id,
            'uetr' => $t->uetr,
            'correlation_id' => $t->correlation_id,
            'created_at' => $t->created_at->toIso8601String(),
            'updated_at' => $t->updated_at->toIso8601String(),
        ];
    }
}
