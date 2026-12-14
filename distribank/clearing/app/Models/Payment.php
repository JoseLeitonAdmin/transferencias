<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $guarded = [];

    protected $casts = ['status' => PaymentStatus::class, 'amount' => 'string'];

    /** @return BelongsTo<Participant, $this> */
    public function debtor(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'debtor_participant_id');
    }

    /** @return BelongsTo<Participant, $this> */
    public function creditor(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'creditor_participant_id');
    }

    /** @return BelongsTo<SettlementCycle, $this> */
    public function cycle(): BelongsTo
    {
        return $this->belongsTo(SettlementCycle::class, 'cycle_id');
    }
}
