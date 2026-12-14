<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\LoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function __construct(private readonly LoginService $login)
    {
    }

    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $user = $this->login->attempt($data['email'], $data['password'], 'web');
        if ($user === null) {
            return back()->withInput($request->only('email'))->withErrors(['email' => 'Credenciales inválidas.']);
        }
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('monitor'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
