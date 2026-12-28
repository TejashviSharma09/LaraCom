<?php

namespace App\Http\Controllers;

use App\Actions\Auth\RevokeCredentials;
use App\Models\User;
use App\Rules\PasswordByteLimit;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class PasswordResetController extends Controller
{
    public function send(Request $request): JsonResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        try {
            Password::sendResetLink($data);
        } catch (\Symfony\Component\Mailer\Exception\TransportExceptionInterface $exception) {
            report($exception);
        }

        // Use identical responses for unknown emails and throttled requests.
        return response()->json(['message' => 'If the account exists, a reset link will be sent.']);
    }

    public function reset(Request $request, RevokeCredentials $revoke): JsonResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', new PasswordByteLimit, PasswordRule::min(12)],
        ]);

        // Serialize reset-token consumption for the same canonical account on shared cache.
        try {
            $status = Cache::lock('auth:reset:'.hash('sha256', $data['email']), 30)->block(5, function () use ($data, $revoke) {
                return Password::reset($data, function (User $user, string $password) use ($revoke): void {
                    DB::transaction(function () use ($user, $password, $revoke): void {
                        $user->forceFill([
                            'password' => Hash::make($password),
                            'remember_token' => Str::random(60),
                        ])->save();
                        $revoke($user, false); // The broker deletes the consumed reset token.
                    });
                    event(new PasswordReset($user));
                });
            });
        } catch (LockTimeoutException) {
            return response()->json(['message' => 'Please retry shortly.'], 429);
        }

        if ($status !== Password::PasswordReset) {
            return response()->json(['message' => 'The reset link is invalid or expired.'], 422);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Password reset. Sign in again.']);
    }
}
