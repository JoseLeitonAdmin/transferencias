<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/** RF-01.2: bloqueo de 15 min tras 5 intentos fallidos consecutivos; mensaje de error siempre genérico. */
class LoginService
{
    public function attempt(string $email, string $password, string $channel): ?User
    {
        $user = User::query()->where('email', mb_strtolower(trim($email)))->first();

        if ($user === null) {
            Hash::check($password, '$2y$10$abcdefghijklmnopqrstuuK4W3t7w0wL2Y0m4o4W6q6b9mQ0b3e0e'); // tiempo constante aproximado
            Log::channel('security')->warning('login_failed', ['reason' => 'unknown_user', 'channel' => $channel]);

            return null;
        }

        if ($user->isLocked()) {
            Log::channel('security')->warning('login_blocked', ['user_id' => $user->id, 'channel' => $channel]);

            return null;
        }

        if (! Hash::check($password, $user->password)) {
            $attempts = $user->failed_attempts + 1;
            $max = (int) config('distribank.login.max_attempts');
            $user->failed_attempts = $attempts >= $max ? 0 : $attempts;
            $user->locked_until = $attempts >= $max ? now()->addMinutes((int) config('distribank.login.lock_minutes')) : null;
            $user->save();
            Log::channel('security')->warning('login_failed', [
                'reason' => 'bad_password', 'user_id' => $user->id, 'attempts' => $attempts, 'locked' => $attempts >= $max, 'channel' => $channel,
            ]);

            return null;
        }

        $user->forceFill(['failed_attempts' => 0, 'locked_until' => null])->save();

        return $user;
    }
}
