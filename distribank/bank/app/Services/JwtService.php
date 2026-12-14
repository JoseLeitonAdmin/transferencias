<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\RevokedToken;
use App\Models\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Str;
use stdClass;

/** JWT HS256 de usuario para la API externa (RF-07, RFC 7519). Sin datos sensibles en las claims. */
class JwtService
{
    private function secret(): string
    {
        return (string) config('distribank.jwt.secret');
    }

    /** @param list<string>|null $requested scopes pedidos; se intersectan con los permitidos por rol */
    public function issue(User $user, ?array $requested = null): array
    {
        $allowed = $user->scopes();
        $scopes = $requested === null ? $allowed : array_values(array_intersect($requested, $allowed));

        $now = time();
        $ttl = (int) config('distribank.jwt.ttl');
        $claims = [
            'sub' => (string) $user->id,
            'role' => $user->role,
            'scopes' => $scopes,
            'jti' => (string) Str::uuid(),
            'iat' => $now,
            'exp' => $now + $ttl,
        ];

        return [
            'access_token' => JWT::encode($claims, $this->secret(), 'HS256'),
            'token_type' => 'Bearer',
            'expires_in' => $ttl,
            'scopes' => $scopes,
        ];
    }

    /** @throws \Throwable si la firma es inválida o el token expiró */
    public function decode(string $token): stdClass
    {
        JWT::$leeway = 5;

        return JWT::decode($token, new Key($this->secret(), 'HS256'));
    }

    public function isRevoked(string $jti): bool
    {
        return RevokedToken::query()->where('jti', $jti)->exists();
    }

    public function revoke(stdClass $claims): void
    {
        RevokedToken::query()->insertOrIgnore([
            'jti' => $claims->jti,
            'expires_at' => date('Y-m-d H:i:sP', (int) $claims->exp),
        ]);
    }
}
