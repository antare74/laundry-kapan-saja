<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#F7F9FC">
    <title>Lengkapi Toko KapanSaja Laundry</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
<body class="bg-[#F7F9FC] text-slate-900 min-h-screen flex items-center justify-center p-4 antialiased" style="font-family: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif;">
    <div class="w-full max-w-xl bg-white border border-slate-200 rounded-2xl p-8 shadow-sm">
        <div class="flex items-center justify-between mb-5 text-sm">
            <span class="px-3 py-1 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 text-xs font-semibold">Akun Google Terhubung</span>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="text-slate-500 hover:text-slate-900 font-medium">Keluar</button>
            </form>
        </div>

        <div class="flex items-center gap-2.5 mb-3">
            <span class="grid size-9 place-items-center rounded-xl bg-blue-700 text-xs font-bold text-white">KS</span>
            <div>
                <div class="font-bold text-base leading-none text-slate-900">KapanSaja Laundry</div>
                <div class="text-xs text-slate-500 mt-0.5 font-mono">laundry.kapansaja.com</div>
            </div>
        </div>

        <h1 class="text-2xl font-bold text-slate-900">Lengkapi data toko Anda.</h1>
        <p class="text-slate-500 text-sm mt-1">Masuk dengan Google berhasil. Isi bagian yang belum ada, lalu ruang kerja langsung siap dipakai. Belum ada pembayaran sekarang.</p>

        <div class="mt-4 p-3 rounded-xl bg-blue-50 border border-blue-200 text-xs text-blue-800">
            Terhubung sebagai <strong class="font-semibold">{{ $user->email }}</strong>
        </div>

        @if ($errors->any())
            <div class="mt-4 p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm">
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach ($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('onboarding.complete') }}" class="mt-5 space-y-4">
            @csrf
            <div>
                <label for="laundry_name" class="block text-sm font-semibold text-slate-700 mb-1.5">Nama Usaha Laundry</label>
                <input id="laundry_name" type="text" name="laundry_name" value="{{ old('laundry_name') }}" placeholder="Contoh: Prima Laundry" required class="w-full px-4 py-2.5 rounded-xl bg-white border border-slate-300 text-base focus:border-blue-700 outline-none">
            </div>
            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label for="owner_name" class="block text-sm font-semibold text-slate-700 mb-1.5">Nama Pemilik</label>
                    <input id="owner_name" type="text" name="owner_name" value="{{ old('owner_name', $user->name) }}" required class="w-full px-4 py-2.5 rounded-xl bg-white border border-slate-300 text-base focus:border-blue-700 outline-none">
                </div>
                <div>
                    <label for="phone_wa" class="block text-sm font-semibold text-slate-700 mb-1.5">Nomor WhatsApp</label>
                    <input id="phone_wa" type="text" name="phone_wa" value="{{ old('phone_wa') }}" placeholder="0812xxxxxxxx" required class="w-full px-4 py-2.5 rounded-xl bg-white border border-slate-300 text-base focus:border-blue-700 outline-none">
                </div>
            </div>
            <div>
                <label for="owner_pin" class="block text-sm font-semibold text-slate-700 mb-1.5">PIN Pembatalan Nota (opsional, 4 sampai 6 angka)</label>
                <input id="owner_pin" type="password" name="owner_pin" inputmode="numeric" placeholder="Opsional, bisa diatur nanti" class="w-full px-4 py-2.5 rounded-xl bg-white border border-slate-300 text-base focus:border-blue-700 outline-none">
                <p class="mt-1.5 text-xs text-slate-500">Dipakai untuk membatalkan nota dan mengubah data sensitif.</p>
            </div>

            <button type="submit" class="w-full py-3 rounded-xl bg-blue-700 hover:bg-blue-800 text-white font-semibold text-base transition">
                Selesaikan & Buka Ruang Kerja
            </button>
        </form>
    </div>
</body>
</html>
