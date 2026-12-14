<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\JwtService;
use App\Services\LoginService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(private readonly JwtService $jwt, private readonly LoginService $login)
    {
    }

    public function token(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'scopes' => ['sometimes', 'array'],
            'scopes.*' => ['string'],
        ]);

        $user = $this->login->attempt($data['email'], $data['password'], 'api');
        if ($user === null) {
            return response()->json(['message' => 'Credenciales inválidas.'], 401);
        }

        return response()->json($this->jwt->issue($user, $data['scopes'] ?? null));
    }

    public function refresh(Request $request): JsonResponse
    {
        $claims = $request->attributes->get('jwt');
        $user = $request->user();
        $this->jwt->revoke($claims);

        return response()->json($this->jwt->issue($user, (array) $claims->scopes));
    }

    public function logout(Request $request): JsonResponse
    {
        $this->jwt->revoke($request->attributes->get('jwt'));

        return response()->json(['message' => 'Token revocado.']);
    }
}
