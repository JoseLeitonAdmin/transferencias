<?php

use App\Logging\StructuredTap;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\NullHandler;
use Monolog\Handler\StreamHandler;

// RF-09.4: registros JSON con nivel, mensaje, correlation-ID y contexto en canales separados.
$stderr = static fn (string $level = 'info'): array => [
    'driver' => 'monolog',
    'level' => $level,
    'handler' => StreamHandler::class,
    'handler_with' => ['stream' => 'php://stderr'],
    'formatter' => JsonFormatter::class,
    'tap' => [StructuredTap::class],
];

$daily = static fn (string $name): array => [
    'driver' => 'daily',
    'path' => storage_path("logs/{$name}.log"),
    'level' => 'info',
    'days' => 30,
    'formatter' => JsonFormatter::class,
    'tap' => [StructuredTap::class],
    'replace_placeholders' => true,
];

$config = [
    'default' => env('LOG_CHANNEL', 'app'),

    'deprecations' => ['channel' => 'null', 'trace' => false],

    'channels' => [
        'app' => $stderr((string) env('LOG_LEVEL', 'info')),
        'security' => $stderr('info'),
        'audit' => ['driver' => 'stack', 'channels' => ['audit_stderr', 'audit_file'], 'ignore_exceptions' => true],
        'iso' => ['driver' => 'stack', 'channels' => ['iso_stderr', 'iso_file'], 'ignore_exceptions' => true],
        'audit_stderr' => $stderr('info'),
        'iso_stderr' => $stderr('info'),
        'audit_file' => $daily('audit'),
        'iso_file' => $daily('iso'),
        'null' => ['driver' => 'monolog', 'handler' => NullHandler::class],
    ],
];

// El nombre del canal (app, security, audit, iso) viaja en cada registro JSON como "channel".
foreach ($config['channels'] as $name => &$channel) {
    if (in_array($channel['driver'], ['monolog', 'daily', 'stack'], true)) {
        $channel['name'] = $name;
    }
}
unset($channel);

return $config;
