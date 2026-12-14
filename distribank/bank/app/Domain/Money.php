<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exceptions\InvalidAmountException;
use JsonSerializable;
use Stringable;

/** Objeto de valor: importe en USD con 2 decimales y aritmética BCMath (nunca float). */
final readonly class Money implements JsonSerializable, Stringable
{
    private function __construct(public string $amount)
    {
    }

    /** Parsea una entrada de usuario: solo dígitos con hasta 2 decimales. */
    public static function parse(string|int $value): self
    {
        $s = trim((string) $value);
        if (preg_match('/^\d{1,16}(\.\d{1,2})?$/', $s) !== 1) {
            throw new InvalidAmountException('MONTO_INVALIDO');
        }

        return new self(bcadd($s, '0', 2));
    }

    /** Importe leído de la base de datos (numeric). */
    public static function fromDb(string|int $value): self
    {
        return new self(bcadd((string) $value, '0', 2));
    }

    public static function zero(): self
    {
        return new self('0.00');
    }

    public function add(self $o): self
    {
        return new self(bcadd($this->amount, $o->amount, 2));
    }

    public function sub(self $o): self
    {
        return new self(bcsub($this->amount, $o->amount, 2));
    }

    public function compare(self $o): int
    {
        return bccomp($this->amount, $o->amount, 2);
    }

    public function isPositive(): bool
    {
        return bccomp($this->amount, '0', 2) > 0;
    }

    public function isNegative(): bool
    {
        return bccomp($this->amount, '0', 2) < 0;
    }

    public function greaterThan(self $o): bool
    {
        return $this->compare($o) > 0;
    }

    public function __toString(): string
    {
        return $this->amount;
    }

    public function jsonSerialize(): string
    {
        return $this->amount;
    }
}
