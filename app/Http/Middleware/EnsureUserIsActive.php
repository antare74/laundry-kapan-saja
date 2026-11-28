<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Putuskan sesi user yang dinonaktifkan Owner saat masih login.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->user()->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort_if($request->expectsJson(), 401, 'Akun Anda telah dinonaktifkan.');

            return redirect()->route('login')->withErrors(['email' => 'Akun ini tidak aktif. Hubungi pemilik toko.']);
        }

        return $next($request);
    }
}
