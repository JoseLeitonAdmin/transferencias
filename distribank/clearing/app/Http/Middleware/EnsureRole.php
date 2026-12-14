<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        if ($request->user()?->role !== $role) {
            Log::channel('security')->warning('role_denied', ['required' => $role, 'user_id' => $request->user()?->id, 'path' => $request->path()]);
            abort(403, 'No autorizado.');
        }

        return $next($request);
    }
}
