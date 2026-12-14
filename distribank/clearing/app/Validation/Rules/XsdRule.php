<?php

declare(strict_types=1);

namespace App\Validation\Rules;

use App\Domain\Exceptions\PaymentRejectedException;
use App\Validation\ValidationContext;
use App\Validation\ValidationRule;
use DistriBank\Iso20022\Exceptions\InvalidIsoMessageException;
use DistriBank\Iso20022\Parsers\Pacs008Parser;

/** FF01: el XML debe cumplir el XSD de pacs.008.001.14 (RF-06.2). */
class XsdRule extends ValidationRule
{
    public function __construct(private readonly Pacs008Parser $parser)
    {
    }

    protected function check(ValidationContext $c): void
    {
        try {
            $c->transfer = $this->parser->parse($c->xml);
        } catch (InvalidIsoMessageException $e) {
            throw new PaymentRejectedException('FF01', $e->getMessage());
        }
    }
}
