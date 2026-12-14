<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use RuntimeException;

/** RF-06.1: InstgAgt no coincide con el emisor del token. */
class SenderMismatchException extends RuntimeException
{
}
