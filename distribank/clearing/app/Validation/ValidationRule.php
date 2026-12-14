<?php

declare(strict_types=1);

namespace App\Validation;

/** Chain of Responsibility: cada eslabón valida un aspecto y corta con su código ISO. */
abstract class ValidationRule
{
    private ?ValidationRule $next = null;

    public function setNext(ValidationRule $rule): ValidationRule
    {
        $this->next = $rule;

        return $rule;
    }

    final public function handle(ValidationContext $context): void
    {
        $this->check($context);
        $this->next?->handle($context);
    }

    /** @throws \App\Domain\Exceptions\PaymentRejectedException con el código ISO del incumplimiento */
    abstract protected function check(ValidationContext $context): void;
}
