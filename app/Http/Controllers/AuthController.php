<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\ServicePackage;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (Auth::check()) {
            return redirect(Auth::user()->tenant_id ? route('workspace') : route('onboarding'));
        }

        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = 'login-account:'.Str::lower($credentials['email']);

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return back()->withErrors([
                'email' => 'Terlalu banyak percobaan masuk. Coba lagi dalam '.(int) ceil(RateLimiter::availableIn($throttleKey) / 60).' menit.',
            ])->onlyInput('email');
        }

        if (Auth::attempt([...$credentials, 'is_active' => true], $request->boolean('remember'))) {
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();

            return redirect()->intended('/app');
        }

        RateLimiter::hit($throttleKey, 900);

        return back()->withErrors([
            'email' => 'Email atau kata sandi tidak cocok.',
        ])->onlyInput('email');
    }

    public function quickLogin(Request $request)
    {
        abort_unless(app()->environment('local', 'testing') && in_array($request->ip(), ['127.0.0.1', '::1'], true), 403);

        $email = $request->input('email');
        $user = User::where('email', $email)->firstOrFail();
        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/app');
    }

    public function showForgotPassword()
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request)
    {
        $request->validate(['email' => ['required', 'email']]);

        $status = Password::sendResetLink($request->only('email'));

        if ($status === Password::RESET_THROTTLED) {
            return back()->withErrors(['email' => 'Tunggu sebentar sebelum meminta link reset lagi.'])->onlyInput('email');
        }

        // Pesan sama untuk email terdaftar maupun tidak, agar daftar akun tidak bisa ditebak.
        return back()->with('status', 'Jika email terdaftar, link reset kata sandi sudah kami kirim. Cek kotak masuk atau folder spam.');
    }

    public function showResetPassword(Request $request, string $token)
    {
        return view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email', '')]);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => 'Link reset tidak valid atau sudah kedaluwarsa. Minta link baru.'])->onlyInput('email');
        }

        return redirect('/login')->with('status', 'Kata sandi berhasil diganti. Silakan masuk dengan kata sandi baru.');
    }

    public function showRegister()
    {
        if (Auth::check()) {
            return redirect(Auth::user()->tenant_id ? route('workspace') : route('onboarding'));
        }

        return view('auth.register');
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'laundry_name' => ['required', 'string', 'max:120'],
            'owner_name' => ['nullable', 'string', 'max:100'],
            'phone_wa' => ['required', 'string', 'max:30'],
            'email' => ['required', 'email', 'max:120', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'owner_pin' => ['nullable', 'digits_between:4,6'],
        ]);
        $validated['owner_name'] = $validated['owner_name'] ?? 'Pemilik '.Str::limit($validated['laundry_name'], 80, '');

        $user = User::create([
            'name' => $validated['owner_name'],
            'email' => $validated['email'],
            'phone' => $validated['phone_wa'],
            'role' => 'owner',
            'password' => $validated['password'],
            'is_active' => true,
        ]);

        $this->provisionWorkspace($user, $validated);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/app')->with('just_registered', true);
    }

    public function redirectToGoogle()
    {
        if (! config('services.google.enabled') || ! config('services.google.client_id') || ! config('services.google.client_secret')) {
            return redirect()->route('login')->withErrors([
                'email' => 'Login dengan Google belum diaktifkan. Silakan masuk memakai email & password.',
            ]);
        }

        return Socialite::driver('google')->redirect();
    }

    public function handleGoogleCallback(Request $request)
    {
        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('login')->withErrors([
                'email' => 'Login Google gagal. Silakan coba lagi.',
            ]);
        }

        if (! $googleUser->getEmail() || ! $googleUser->getId()) {
            return redirect()->route('login')->withErrors([
                'email' => 'Akun Google tidak memberikan email yang valid.',
            ]);
        }

        $existingUser = User::where('email', $googleUser->getEmail())->first();

        if ($existingUser && $existingUser->google_id && $existingUser->google_id !== $googleUser->getId()) {
            return redirect()->route('login')->withErrors([
                'email' => 'Email ini sudah terhubung dengan akun Google lain.',
            ]);
        }

        $user = User::where('google_id', $googleUser->getId())->first() ?? $existingUser;

        if (! $user) {
            $user = User::create([
                'name' => $googleUser->getName() ?: Str::before($googleUser->getEmail(), '@'),
                'email' => $googleUser->getEmail(),
                'google_id' => $googleUser->getId(),
                'password' => Hash::make(Str::random(40)),
                'email_verified_at' => now(),
                'role' => 'owner',
                'is_active' => true,
            ]);
        } elseif (! $user->google_id) {
            $user->forceFill([
                'google_id' => $googleUser->getId(),
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();
        }

        if (! $user->is_active) {
            return redirect()->route('login')->withErrors([
                'email' => 'Akun ini tidak aktif. Hubungi pemilik toko.',
            ]);
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        if (! $user->tenant_id) {
            return redirect()->route('onboarding');
        }

        return redirect()->intended('/app');
    }

    public function showOnboarding()
    {
        $user = Auth::user();

        if ($user->tenant_id) {
            return redirect()->route('workspace');
        }

        return view('auth.onboarding', ['user' => $user]);
    }

    public function completeOnboarding(Request $request)
    {
        $user = Auth::user();

        if ($user->tenant_id) {
            return redirect()->route('workspace');
        }

        $validated = $request->validate([
            'laundry_name' => ['required', 'string', 'max:120'],
            'owner_name' => ['nullable', 'string', 'max:100'],
            'phone_wa' => ['required', 'string', 'max:30'],
            'owner_pin' => ['nullable', 'digits_between:4,6'],
        ]);
        $validated['owner_name'] = $validated['owner_name'] ?? $user->name;

        $this->provisionWorkspace($user, $validated);

        return redirect('/app')->with('just_registered', true);
    }

    /**
     * @param  array{laundry_name: string, owner_name: string, phone_wa: string, owner_pin?: string|null}  $data
     */
    private function provisionWorkspace(User $owner, array $data): void
    {
        DB::transaction(function () use ($owner, $data) {
            $slugBase = Str::slug($data['laundry_name']) ?: 'laundry';
            $slug = $slugBase.'-'.Str::lower(Str::random(5));

            $tenant = Tenant::create([
                'name' => $data['laundry_name'],
                'slug' => $slug,
                'owner_name' => $data['owner_name'],
                'phone_wa' => $data['phone_wa'],
                'plan' => 'umkm_100k',
                'status' => 'active',
                'max_branches' => 3,
                'trial_ends_at' => now()->addDays(30),
                'subscription_ends_at' => now()->addDays(30),
                'wa_token_balance' => 25,
                'owner_pin_hash' => Hash::make($data['owner_pin'] ?? Str::random(40)),
            ]);

            $mainBranch = Branch::withoutGlobalScopes()->create([
                'tenant_id' => $tenant->id,
                'code' => 'CBG-01',
                'name' => 'Cabang Utama',
                'address' => Branch::DEFAULT_ADDRESS,
                'phone_wa' => $data['phone_wa'],
                'free_delivery_min_kg' => 5,
                'delivery_fee_flat' => 10000,
                'receipt_footer_terms' => 'Klaim maks 1x24 jam disertai nota. Ganti rugi kelalaian toko maks 10x jasa cuci item terkait. Lewat 30 hari tidak diambil di luar tanggung jawab kami.',
                'detergent_stock_ml' => 10000,
                'detergent_ml_per_kg' => 35,
                'is_main' => true,
                'is_active' => true,
            ]);

            $defaults = [
                ['name' => 'Cuci Setrika Reguler', 'category' => 'kiloan', 'unit_type' => 'kg', 'price' => 8000, 'min_qty' => 3, 'estimated_hours' => 48, 'commission_wash_per_unit' => 400, 'commission_iron_per_unit' => 1000],
                ['name' => 'Kilat Express 6 Jam', 'category' => 'express', 'unit_type' => 'kg', 'price' => 15000, 'min_qty' => 2, 'estimated_hours' => 6, 'commission_wash_per_unit' => 600, 'commission_iron_per_unit' => 1500],
                ['name' => 'Cuci Sepatu / Bedcover', 'category' => 'satuan', 'unit_type' => 'pcs', 'price' => 35000, 'min_qty' => 1, 'estimated_hours' => 48, 'commission_wash_per_unit' => 4000, 'commission_iron_per_unit' => 0],
                ['name' => 'Cuci Karpet Meteran (P x L)', 'category' => 'meteran', 'unit_type' => 'm2', 'price' => 20000, 'min_qty' => 1, 'estimated_hours' => 72, 'commission_wash_per_unit' => 2500, 'commission_iron_per_unit' => 0],
            ];

            foreach ($defaults as $pkg) {
                ServicePackage::withoutGlobalScopes()->create(array_merge($pkg, [
                    'tenant_id' => $tenant->id,
                    'commission_pack_per_unit' => 200,
                    'is_active' => true,
                ]));
            }

            CashierShift::withoutGlobalScopes()->create([
                'tenant_id' => $tenant->id,
                'branch_id' => $mainBranch->id,
                'cashier_user_id' => $owner->id,
                'cashier_name' => $owner->name,
                'opening_cash' => 150000,
                'system_expected_cash' => 150000,
                'status' => 'open',
                'opened_at' => now(),
            ]);

            $owner->forceFill([
                'tenant_id' => $tenant->id,
                'branch_id' => $mainBranch->id,
                'name' => $data['owner_name'],
                'phone' => $data['phone_wa'],
            ])->save();
        });
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
