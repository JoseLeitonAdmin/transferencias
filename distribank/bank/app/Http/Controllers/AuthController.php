<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\AccountCode;
use App\Models\Account;
use App\Models\User;
use App\Services\LoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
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

        return redirect()->intended($user->isAuditor() ? route('audit.index') : route('dashboard'));
    }

    public function showRegister(): View
    {
        return view('auth.register');
    }

    /** CU-01 / RF-01.1: correo y cédula únicos por banco; cuenta abierta con saldo $0.00. */
    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'national_id' => ['required', 'digits:10', Rule::unique('users', 'national_id')],
            'email' => ['required', 'email', 'max:160', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'national_id.unique' => 'La cédula ya está registrada.',
            'email.unique' => 'El correo ya está registrado.',
        ]);

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'national_id' => $data['national_id'],
                'email' => mb_strtolower($data['email']),
                'password' => $data['password'],
                'role' => User::CLIENTE,
            ]);
            Account::create([
                'code' => AccountCode::make((string) config('distribank.bank_code'), (int) DB::scalar("select nextval('account_number_seq')"))->value,
                'user_id' => $user->id,
                'type' => Account::CLIENTE,
                'balance' => '0.00',
                'status' => Account::ACTIVA,
            ]);

            return $user;
        });

        Log::info('Cliente registrado', ['user_id' => $user->id, 'national_id' => $user->national_id]);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
