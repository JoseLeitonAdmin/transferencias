<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/** RF-07.2: cada endpoint exige su scope; si falta, 403. */
class RequireScope
{
    public function handle(Request $request, Closure $next, string ...$scopes): Response
    {
        $granted = (array) $request->attributes->get('jwt_scopes', []);
        foreach ($scopes as $scope) {
            if (! in_array($scope, $granted, true)) {
                Log::channel('security')->warning('scope_denied', ['required' => $scope, 'user_id' => $request->user()?->id, 'path' => $request->path()]);

                return response()->json(['message' => "Scope insuficiente: se requiere {$scope}."], 403);
            }
        }

        return $next($request);
    }
}
