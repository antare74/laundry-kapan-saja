<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk KapanSaja Laundry</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
<body class="bg-[#F7F9FC] text-slate-900 min-h-screen flex items-center justify-center p-4 antialiased" style="font-family: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif;">
    <div class="w-full max-w-md bg-white border border-slate-200 rounded-2xl p-8 shadow-sm">
        <div class="flex items-center justify-between mb-6 text-sm">
            <a href="/" class="text-slate-500 hover:text-slate-900 font-medium">Beranda</a>
            <a href="/demo" class="text-blue-700 font-semibold hover:underline">Simulasi Tanpa Login</a>
        </div>

        <div class="flex items-center gap-2.5 mb-4">
            <span class="grid size-9 place-items-center rounded-xl bg-blue-700 text-xs font-bold text-white">KS</span>
            <div>
                <div class="font-bold text-base leading-none text-slate-900">KapanSaja Laundry</div>
                <div class="text-xs text-slate-500 mt-0.5 font-mono">laundry.kapansaja.com</div>
            </div>
        </div>

        <h1 class="text-2xl font-bold text-slate-900">Masuk ke Ruang Kerja</h1>
        <p class="text-slate-500 text-sm mt-1">Gunakan akun pemilik, kasir, produksi, kurir, atau superuser.</p>

        @if ($errors->any())
            <div class="mt-4 p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm font-medium">
                {{ $errors->first() }}
            </div>
        @endif
        @if (session('status'))
            <div class="mt-4 p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">
                {{ session('status') }}
            </div>
        @endif

        {{-- Tombol disembunyikan bila OAuth Google belum dikonfigurasi agar tidak berujung error 400 di Google. --}}
        @if (config('services.google.client_id') && config('services.google.enabled'))
            <a href="{{ route('auth.google') }}" class="mt-5 flex w-full items-center justify-center gap-3 rounded-xl border border-slate-300 bg-white py-3 text-sm font-semibold text-slate-800 transition hover:-translate-y-0.5 hover:bg-slate-50 active:translate-y-0">
                <span class="grid size-6 place-items-center rounded-full bg-blue-600 text-xs font-bold text-white">G</span>
                Lanjut dengan Google
            </a>

            <div class="mt-4 flex items-center gap-3 text-xs text-slate-400">
                <span class="h-px flex-1 bg-slate-200"></span>
                atau pakai email
                <span class="h-px flex-1 bg-slate-200"></span>
            </div>
        @endif

        <form method="POST" action="/login" class="mt-4 space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-semibold text-slate-700 mb-1.5">Alamat Email</label>
                <input type="email" name="email" value="{{ old('email') }}" required autocomplete="email" autofocus class="w-full px-4 py-3 rounded-xl bg-white border border-slate-300 text-base focus:border-blue-700 outline-none">
            </div>
            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label class="block text-sm font-semibold text-slate-700">Kata Sandi</label>
                    <a href="{{ route('password.request') }}" class="text-xs text-blue-700 font-semibold hover:underline">Lupa kata sandi?</a>
                </div>
                <input type="password" name="password" required autocomplete="current-password" class="w-full px-4 py-3 rounded-xl bg-white border border-slate-300 text-base focus:border-blue-700 outline-none">
            </div>
            @include('auth.recaptcha', ['action' => 'login'])
            <button type="submit" class="w-full py-3 rounded-xl bg-blue-700 hover:bg-blue-800 text-white font-semibold text-base transition">
                Masuk ke Aplikasi
            </button>
        </form>

        <p class="mt-5 text-center text-sm text-slate-500">
            Belum memiliki akun toko? <a href="/register" class="text-blue-700 font-semibold hover:underline">Daftar Gratis Bulan Pertama</a>
        </p>
    </div>
    @include('partials.analytics')
    @include('partials.meta-pixel')
    @include('partials.crisp')
</body>
</html>
