<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exceptions\InvalidAccountCodeException;
use Stringable;

/** Código de cuenta: EC + código de entidad (4) + número de cuenta (10). RN-04. */
final readonly class AccountCode implements Stringable
{
    public const PATTERN = '/^EC\d{14}$/';

    private function __construct(public string $value)
    {
    }

    public static function from(string $value): self
    {
        $v = strtoupper(trim($value));
        if (preg_match(self::PATTERN, $v) !== 1) {
            throw new InvalidAccountCodeException('CUENTA_DESTINO_INVALIDA', 'Código de cuenta inválido.');
        }

        return new self($v);
    }

    public static function isValid(string $value): bool
    {
        return preg_match(self::PATTERN, strtoupper(trim($value))) === 1;
    }

    public static function make(string $bankCode, int $number): self
    {
        return new self('EC'.$bankCode.str_pad((string) $number, 10, '0', STR_PAD_LEFT));
    }

    /** Caracteres 3 a 6: entidad propietaria de la cuenta. */
    public function bankCode(): string
    {
        return substr($this->value, 2, 4);
    }

    public function masked(): string
    {
        return substr($this->value, 0, 6).'*******'.substr($this->value, -3);
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
