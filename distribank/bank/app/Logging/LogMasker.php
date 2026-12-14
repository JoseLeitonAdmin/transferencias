<?php

declare(strict_types=1);

namespace App\Logging;

/** Enmascara contraseñas, tokens, cédulas y números de cuenta completos. */
final class LogMasker
{
    private const SENSITIVE_KEYS = ['password', 'password_confirmation', 'token', 'access_token', 'authorization', 'secret', 'jwt', 'api_key', 'jti_secret'];

    private const MASK_KEYS = ['national_id', 'cedula'];

    public static function maskString(string $text): string
    {
        // JWT (tres segmentos base64url)
        $text = preg_replace('/eyJ[A-Za-z0-9_-]{5,}\.[A-Za-z0-9_-]{5,}\.[A-Za-z0-9_-]*/', '[JWT]', $text) ?? $text;
        // Códigos de cuenta EC + 14 dígitos
        $text = preg_replace('/\bEC(\d{4})\d{7}(\d{3})\b/', 'EC$1*******$2', $text) ?? $text;

        return $text;
    }

    /** @param array<mixed> $data @return array<mixed> */
    public static function maskArray(array $data): array
    {
        foreach ($data as $key => $value) {
            $k = is_string($key) ? strtolower($key) : '';
            if (in_array($k, self::SENSITIVE_KEYS, true)) {
                $data[$key] = '[OCULTO]';
            } elseif (in_array($k, self::MASK_KEYS, true) && is_string($value)) {
                $data[$key] = str_repeat('*', max(strlen($value) - 3, 0)).substr($value, -3);
            } elseif (is_array($value)) {
                $data[$key] = self::maskArray($value);
            } elseif (is_string($value)) {
                $data[$key] = self::maskString($value);
            }
        }

        return $data;
    }
}
