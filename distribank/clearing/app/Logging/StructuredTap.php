<?php

declare(strict_types=1);

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\LogRecord;

/** Añade correlation-ID y nodo a cada registro y enmascara datos sensibles (restricción 9 de la ERS). */
final class StructuredTap
{
    public function __invoke(Logger $logger): void
    {
        /** @var \Monolog\Logger $monolog */
        $monolog = $logger->getLogger();
        $monolog->pushProcessor(static function (LogRecord $record): LogRecord {
            $extra = $record->extra + [
                'correlation_id' => app(\App\Services\CorrelationContext::class)->id(),
                'node' => config('distribank.bank_code', 'DCL'),
                'channel_name' => $record->channel,
            ];

            return $record->with(
                message: LogMasker::maskString($record->message),
                context: LogMasker::maskArray($record->context),
                extra: $extra,
            );
        });
    }
}
