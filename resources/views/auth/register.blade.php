<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Daftar Toko KapanSaja Laundry</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
<body class="bg-[#F7F9FC] text-slate-900 min-h-screen flex items-center justify-center p-4 antialiased" style="font-family: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif;">
    <div class="w-full max-w-xl bg-white border border-slate-200 rounded-2xl p-8 shadow-sm">
        <div class="flex items-center justify-between mb-5 text-sm">
            <a href="/" class="text-slate-500 hover:text-slate-900 font-medium">Beranda</a>
            <span class="px-3 py-1 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 text-xs font-semibold">Bulan Pertama Gratis</span>
        </div>

        <div class="flex items-center gap-2.5 mb-3">
            <span class="grid size-9 place-items-center rounded-xl bg-blue-700 text-xs font-bold text-white">KS</span>
            <div>
                <div class="font-bold text-base leading-none text-slate-900">KapanSaja Laundry</div>
                <div class="text-xs text-slate-500 mt-0.5 font-mono">laundry.kapansaja.com</div>
            </div>
        </div>

        <h1 class="text-2xl font-bold text-slate-900">Pendaftaran Mitra Laundry UMKM</h1>
        <p class="text-slate-500 text-sm mt-1">Gratis 30 hari pertama. Paket Rp 100.000/bulan sudah mencakup hingga 3 cabang.</p>

        @if ($errors->any())
            <div class="mt-4 p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm">
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach ($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Tombol disembunyikan bila OAuth Google belum dikonfigurasi agar tidak berujung error 400 di Google. --}}
        @if (config('services.google.client_id') && config('services.google.enabled'))
            <a href="{{ route('auth.google') }}" class="mt-5 flex w-full items-center justify-center gap-3 rounded-xl border border-slate-300 bg-white py-3 text-sm font-semibold text-slate-800 transition hover:-translate-y-0.5 hover:bg-slate-50 active:translate-y-0">
                <span class="grid size-6 place-items-center rounded-full bg-blue-600 text-xs font-bold text-white">G</span>
                Daftar dengan Google
            </a>

            <div class="mt-4 flex items-center gap-3 text-xs text-slate-400">
                <span class="h-px flex-1 bg-slate-200"></span>
                atau isi manual
                <span class="h-px flex-1 bg-slate-200"></span>
            </div>
        @endif

        <form method="POST" action="/register" class="mt-4 space-y-4">
            @csrf
            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">Nama Usaha Laundry</label>
                    <input type="text" name="laundry_name" value="{{ old('laundry_name') }}" placeholder="Contoh: Prima Laundry" required class="w-full px-4 py-2.5 rounded-xl bg-white border border-slate-300 text-base focus:border-blue-700 outline-none">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">Nama Pemilik</label>
                    <input type="text" name="owner_name" value="{{ old('owner_name') }}" placeholder="Nama lengkap" required class="w-full px-4 py-2.5 rounded-xl bg-white border border-slate-300 text-base focus:border-blue-700 outline-none">
                </div>
            </div>
            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">Nomor WhatsApp</label>
                    <input type="text" name="phone_wa" value="{{ old('phone_wa') }}" placeholder="0812xxxxxxxx" required class="w-full px-4 py-2.5 rounded-xl bg-white border border-slate-300 text-base focus:border-blue-700 outline-none">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">PIN Otorisasi Pemilik (4 sampai 6 angka)</label>
                    <input type="password" name="owner_pin" placeholder="1234 (Kunci batal nota)" required class="w-full px-4 py-2.5 rounded-xl bg-white border border-slate-300 text-base focus:border-blue-700 outline-none">
                </div>
            </div>
            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">Email Login</label>
                    <input type="email" name="email" value="{{ old('email') }}" placeholder="nama@email.com" required class="w-full px-4 py-2.5 rounded-xl bg-white border border-slate-300 text-base focus:border-blue-700 outline-none">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">Kata Sandi</label>
                    <input type="password" name="password" placeholder="Minimal 6 karakter" required class="w-full px-4 py-2.5 rounded-xl bg-white border border-slate-300 text-base focus:border-blue-700 outline-none">
                </div>
            </div>

            <p class="text-[11px] leading-snug text-slate-500">Dengan mendaftar, Anda menyetujui <a href="{{ route('legal.terms') }}" class="underline" target="_blank" rel="noopener">Syarat Layanan</a> dan <a href="{{ route('legal.privacy') }}" class="underline" target="_blank" rel="noopener">Kebijakan Privasi</a>.</p>

            @include('auth.recaptcha', ['action' => 'register'])

            <button type="submit" class="w-full py-3 rounded-xl bg-blue-700 hover:bg-blue-800 text-white font-semibold text-base transition">
                Buat Akun & Buka Aplikasi
            </button>
        </form>

        <p class="mt-4 text-center text-sm text-slate-500">
            Sudah terdaftar? <a href="/login" class="text-blue-700 font-semibold hover:underline">Masuk di sini</a>
        </p>
    </div>
    @include('partials.crisp')
</body>
</html>
