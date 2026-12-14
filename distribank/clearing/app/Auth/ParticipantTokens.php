<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\Participant;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/** JWT de servicio con cada banco participante: HS256, jti de un solo uso, exp de 60 s (ADR-08). */
class ParticipantTokens
{
    public const TTL = 60;
    public const CODE = 'DCL';

    /** Token que la cámara presenta al banco (iss = DCL, aud = código del banco). */
    public function sign(Participant $participant): string
    {
        $now = time();

        return JWT::encode([
            'iss' => self::CODE,
            'aud' => $participant->code,
            'jti' => (string) Str::uuid(),
            'iat' => $now,
            'exp' => $now + self::TTL,
        ], $participant->secret, 'HS256');
    }

    /** Autentica al banco emisor: el secreto se elige por el iss del token y luego se verifica la firma. */
    public function authenticate(string $token): Participant
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new RuntimeException('Token mal formado.');
        }
        $unverified = json_decode((string) JWT::urlsafeB64Decode($parts[1]), true);
        $participant = Participant::query()->where('code', (string) ($unverified['iss'] ?? ''))->first();
        if ($participant === null || ! $participant->isActive()) {
            throw new RuntimeException('Emisor desconocido o inactivo.');
        }

        JWT::$leeway = 5;
        $claims = (array) JWT::decode($token, new Key($participant->secret, 'HS256'));
        if (($claims['aud'] ?? null) !== self::CODE || ($claims['iss'] ?? null) !== $participant->code) {
            throw new RuntimeException('Audiencia o emisor incorrecto.');
        }
        $jti = (string) ($claims['jti'] ?? '');
        if ($jti === '' || ! Cache::add('svc_jti:'.$jti, true, self::TTL * 2)) {
            throw new RuntimeException('Token reutilizado.');
        }

        return $participant;
    }
}
