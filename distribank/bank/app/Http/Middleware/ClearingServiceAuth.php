<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Clearing\ServiceTokenSigner;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** RF-05.4: verifica el JWT de servicio de cada mensaje recibido de la cámara. */
class ClearingServiceAuth
{
    public function __construct(private readonly ServiceTokenSigner $signer)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->bearerToken();
        try {
            $this->signer->verify($token);
        } catch (Throwable $e) {
            Log::channel('security')->warning('service_token_rejected', ['reason' => $e->getMessage(), 'ip' => $request->ip()]);

            return response()->json(['message' => 'JWT de servicio inválido.'], 401);
        }

        return $next($request);
    }
}
