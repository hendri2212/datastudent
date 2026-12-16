<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RejectInactiveAccounts
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Akun dinonaktifkan karena data siswa berada di Tempat Sampah.',
            ]);
        }

        if ($user && $user->session_token !== null
            && ! hash_equals($user->session_token, (string) $request->session()->get('auth_session_token'))) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Akun ini baru saja masuk dari perangkat lain.',
            ]);
        }

        if ($user && $user->session_token !== null
            && (! $user->session_last_seen_at || $user->session_last_seen_at->lessThan(now()->subMinute()))) {
            $user->forceFill(['session_last_seen_at' => now()])->save();
        }

        return $next($request);
    }
}
