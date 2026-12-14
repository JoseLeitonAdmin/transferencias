<?php

declare(strict_types=1);

namespace App\Clearing;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/** JWT de servicio banco↔cámara: HS256, iss/aud, jti de un solo uso, exp de 60 s (ADR-08). */
class ServiceTokenSigner
{
    public const TTL = 60;

    public function sign(string $audience): string
    {
        $now = time();

        return JWT::encode([
            'iss' => config('distribank.bank_code'),
            'aud' => $audience,
            'jti' => (string) Str::uuid(),
            'iat' => $now,
            'exp' => $now + self::TTL,
        ], (string) config('distribank.clearing.secret'), 'HS256');
    }

    /** @return array<string,mixed> claims */
    public function verify(string $token): array
    {
        JWT::$leeway = 5;
        $claims = (array) JWT::decode($token, new Key((string) config('distribank.clearing.secret'), 'HS256'));

        if (($claims['iss'] ?? null) !== config('distribank.clearing.code')) {
            throw new RuntimeException('Emisor no autorizado.');
        }
        if (($claims['aud'] ?? null) !== config('distribank.bank_code')) {
            throw new RuntimeException('Audiencia incorrecta.');
        }
        $jti = (string) ($claims['jti'] ?? '');
        // jti de un solo uso: Cache::add devuelve false si ya existía
        if ($jti === '' || ! Cache::add('svc_jti:'.$jti, true, self::TTL * 2)) {
            throw new RuntimeException('Token reutilizado.');
        }

        return $claims;
    }
}
