<?php

declare(strict_types=1);

namespace App\Transfers;

use App\Data\TransferResult;
use App\Domain\Exceptions\InsufficientFundsException;
use App\Domain\Exceptions\InvalidAmountException;
use App\Domain\Exceptions\TransferRejectedException;
use App\Domain\Money;
use App\Domain\TransferStatus;
use App\Models\Transfer;
use App\Services\TransitionService;

/**
 * Template Method (RN-02, RN-03): el flujo común (validar → liquidar → rechazar ante fallo)
 * queda fijo; cada subclase varía solo settle().
 */
abstract class AbstractTransferStrategy implements TransferStrategy
{
    public function __construct(protected readonly TransitionService $transitions)
    {
    }

    final public function execute(Transfer $transfer): TransferResult
    {
        $transfer->type = $this->type();
        $transfer->save();

        try {
            $this->validate($transfer);

            return $this->settle($transfer);
        } catch (InsufficientFundsException) {
            return $this->reject($transfer, 'FONDOS_INSUFICIENTES');
        } catch (TransferRejectedException $e) {
            return $this->reject($transfer, $e->reason);
        }
    }

    abstract protected function type(): string;

    /** Liquida la transferencia; puede lanzar InsufficientFundsException o TransferRejectedException. */
    abstract protected function settle(Transfer $t): TransferResult;

    /** Reglas previas a cualquier bloqueo: monto (RN-02), cuenta origen y destino distinto. */
    protected function validate(Transfer $t): void
    {
        try {
            $amount = Money::parse($t->requested_amount);
        } catch (InvalidAmountException) {
            throw new TransferRejectedException('MONTO_INVALIDO');
        }
        if (! $amount->isPositive()) {
            throw new TransferRejectedException('MONTO_INVALIDO');
        }
        if ($amount->greaterThan(Money::parse(config('distribank.limits.max_amount')))) {
            throw new TransferRejectedException('LIMITE_EXCEDIDO');
        }
        $t->amount = $amount->amount;
        $t->save();

        $origin = $t->origin;
        if (! $origin->isClient() || ! $origin->isActive()) {
            throw new TransferRejectedException('CUENTA_ORIGEN_INACTIVA');
        }
        if ($origin->code === $t->destination_code) {
            throw new TransferRejectedException('MISMA_CUENTA');
        }
    }

    protected function reject(Transfer $t, string $reason): TransferResult
    {
        $t->refresh();
        $this->transitions->transfer($t, TransferStatus::RECHAZADA, $reason);

        return new TransferResult($t);
    }
}
