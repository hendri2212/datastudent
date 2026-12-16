<?php

namespace App\Http\Responses;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class LoginResponse implements LoginResponseContract
{
    public function toResponse($request)
    {
        $user = Auth::user();
        if ($user) {
            $sessionToken = Str::random(64);
            $sessionStarted = DB::transaction(function () use ($user, $request, $sessionToken): bool {
                $lockedUser = User::query()->lockForUpdate()->find($user->id);

                if (! $lockedUser) {
                    return false;
                }

                $lastSeen = $lockedUser->session_last_seen_at;
                $sessionIsActive = $lockedUser->session_token !== null
                    && $lastSeen !== null
                    && $lastSeen->greaterThan(now()->subMinutes((int) config('session.lifetime')));

                if ($sessionIsActive) {
                    return false;
                }

                $lockedUser->forceFill([
                    'session_token' => $sessionToken,
                    'session_last_seen_at' => now(),
                ])->save();

                $request->session()->put('auth_session_token', $sessionToken);

                return true;
            });

            if (! $sessionStarted) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return $request->wantsJson()
                    ? response()->json(['message' => 'Akun masih aktif di perangkat lain.'], 409)
                    : redirect()->route('login')->withErrors([
                        'email' => 'Akun masih aktif di perangkat lain. Keluar dari perangkat tersebut terlebih dahulu.',
                    ]);
            }

        }

        if ($user?->isStudent()) {
            return $request->wantsJson()
                ? response()->json(['two_factor' => false])
                : redirect()->route('home');
        }

        return $request->wantsJson()
            ? response()->json(['two_factor' => false])
            : redirect()->route('dashboard');
    }
}
