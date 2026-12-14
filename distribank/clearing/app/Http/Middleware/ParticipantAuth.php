<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Auth\ParticipantTokens;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** RF-06.1: autentica al banco emisor por JWT de servicio. */
class ParticipantAuth
{
    public function __construct(private readonly ParticipantTokens $tokens)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $participant = $this->tokens->authenticate((string) $request->bearerToken());
        } catch (Throwable $e) {
            Log::channel('security')->warning('participant_token_rejected', ['reason' => $e->getMessage(), 'ip' => $request->ip()]);

            return response()->json(['message' => 'JWT de servicio inválido.'], 401);
        }
        $request->attributes->set('participant', $participant);

        return $next($request);
    }
}
