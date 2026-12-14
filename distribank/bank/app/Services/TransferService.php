<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\TransferRequestData;
use App\Data\TransferResult;
use App\Domain\AccountCode;
use App\Domain\Exceptions\IdempotencyConflictException;
use App\Domain\Exceptions\InvalidAccountCodeException;
use App\Domain\Exceptions\TransferRejectedException;
use App\Domain\TransferStatus;
use App\Models\Account;
use App\Models\Transfer;
use App\Transfers\TransferStrategyFactory;
use Illuminate\Database\UniqueConstraintViolationException;

/** Idempotencia y orquestación de transferencias (RN-03). Las reglas viven en las estrategias. */
class TransferService
{
    public function __construct(
        private readonly TransferStrategyFactory $factory,
        private readonly TransitionService $transitions,
        private readonly AuditService $audit,
        private readonly CorrelationContext $correlation,
    ) {
    }

    /** @throws IdempotencyConflictException misma clave con otro contenido (409) */
    public function transfer(TransferRequestData $d): TransferResult
    {
        $hash = $d->contentHash();

        if ($existing = $this->find($d)) {
            return $this->replay($existing, $hash);
        }

        try {
            $transfer = Transfer::create([
                'user_id' => $d->user->id,
                'origin_account_id' => (int) Account::query()->where('code', strtoupper(trim($d->originCode)))->value('id'),
                'idempotency_key' => $d->idempotencyKey,
                'payload_hash' => $hash,
                'destination_code' => mb_substr(strtoupper(trim($d->destinationCode)), 0, 40),
                'amount' => '0.00',
                'requested_amount' => mb_substr(trim($d->amount), 0, 40),
                'description' => $d->description !== null ? mb_substr($d->description, 0, 140) : null,
                'status' => TransferStatus::PENDIENTE,
                'correlation_id' => $this->correlation->id(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Carrera entre dos solicitudes con la misma clave: gana la primera
            return $this->replay($this->find($d), $hash);
        }

        $this->audit->record('TRANSFER', (string) $transfer->id, 'TRANSFER_PENDIENTE', null, 'PENDIENTE', null, [
            'amount' => $transfer->requested_amount,
        ], $transfer->correlation_id);

        try {
            $strategy = $this->factory->for(AccountCode::from($d->destinationCode));
        } catch (InvalidAccountCodeException|TransferRejectedException $e) {
            $this->transitions->transfer($transfer, TransferStatus::RECHAZADA, $e->reason);

            return new TransferResult($transfer->refresh());
        }

        return $strategy->execute($transfer);
    }

    private function find(TransferRequestData $d): ?Transfer
    {
        return Transfer::query()
            ->where('user_id', $d->user->id)
            ->where('idempotency_key', $d->idempotencyKey)
            ->first();
    }

    private function replay(?Transfer $existing, string $hash): TransferResult
    {
        if ($existing === null) {
            throw new \LogicException('Transferencia idempotente no encontrada.');
        }
        if (! hash_equals($existing->payload_hash, $hash)) {
            throw new IdempotencyConflictException();
        }

        return new TransferResult($existing, replayed: true);
    }
}
