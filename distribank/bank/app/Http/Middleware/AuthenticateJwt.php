<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\JwtService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** RF-07: verifica firma, vigencia y revocación del JWT; deja el usuario y los scopes en la petición. */
class AuthenticateJwt
{
    public function __construct(private readonly JwtService $jwt)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if ($token === null || $token === '') {
            return $this->deny($request, 'Token ausente.');
        }

        try {
            $claims = $this->jwt->decode($token);
            if (! isset($claims->jti, $claims->sub) || $this->jwt->isRevoked((string) $claims->jti)) {
                return $this->deny($request, 'Token revocado o inválido.');
            }
        } catch (Throwable) {
            return $this->deny($request, 'Token inválido o expirado.');
        }

        $user = User::query()->find($claims->sub);
        if ($user === null) {
            return $this->deny($request, 'Usuario inexistente.');
        }

        Auth::setUser($user);
        $request->attributes->set('jwt', $claims);
        $request->attributes->set('jwt_scopes', (array) ($claims->scopes ?? []));

        return $next($request);
    }

    private function deny(Request $request, string $message): Response
    {
        Log::channel('security')->warning('token_rejected', ['reason' => $message, 'path' => $request->path(), 'ip' => $request->ip()]);

        return response()->json(['message' => $message], 401);
    }
}
