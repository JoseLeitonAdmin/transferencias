<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\CorrelationContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** RF-09.1: genera o propaga el correlation-ID y lo devuelve en X-Correlation-ID. */
class CorrelationId
{
    public function __construct(private readonly CorrelationContext $context)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $incoming = (string) $request->header('X-Correlation-ID', '');
        $this->context->set(Str::isUuid($incoming) ? strtolower($incoming) : (string) Str::uuid());

        $response = $next($request);
        $response->headers->set('X-Correlation-ID', $this->context->id());

        return $response;
    }
}
