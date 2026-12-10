<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class VerifyRecaptcha
{
    /**
     * Verifikasi token reCAPTCHA v3 ke Google. Dilewati bila kunci belum dikonfigurasi
     * (lokal dan tes); bila dikonfigurasi, token hilang atau skor rendah ditolak.
     */
    public function handle(Request $request, Closure $next, string $action): Response
    {
        $secret = (string) config('services.recaptcha.secret');

        if ($secret === '' || ! config('services.recaptcha.site_key')) {
            return $next($request);
        }

        if (! $this->passes($request, $secret, $action)) {
            return back()
                ->withInput($request->except(['password', 'password_confirmation', 'owner_pin']))
                ->withErrors(['recaptcha' => 'Verifikasi keamanan gagal. Muat ulang halaman lalu coba lagi.']);
        }

        return $next($request);
    }

    private function passes(Request $request, string $secret, string $action): bool
    {
        $token = (string) $request->input('recaptcha_token');

        if ($token === '') {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(5)->post('https://www.google.com/recaptcha/api/siteverify', [
                'secret' => $secret,
                'response' => $token,
                'remoteip' => $request->ip(),
            ]);
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        $result = $response->json();

        return $response->successful()
            && ($result['success'] ?? false) === true
            && ($result['action'] ?? null) === $action
            && (float) ($result['score'] ?? 0) >= (float) config('services.recaptcha.min_score');
    }
}
