<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Atur Kata Sandi Baru KapanSaja Laundry</title>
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

        <h1 class="text-2xl font-bold text-slate-900">Atur Kata Sandi Baru</h1>
        <p class="text-slate-500 text-sm mt-1">Minimal 6 karakter.</p>

        @if ($errors->any())
            <div class="mt-4 p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm font-medium">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('password.update') }}" class="mt-4 space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div>
                <label class="block text-sm font-semibold text-slate-700 mb-1.5">Alamat Email</label>
                <input type="email" name="email" value="{{ old('email', $email) }}" required class="w-full px-4 py-3 rounded-xl bg-white border border-slate-300 text-base focus:border-blue-700 outline-none">
            </div>
            <div>
                <label class="block text-sm font-semibold text-slate-700 mb-1.5">Kata Sandi Baru</label>
                <input type="password" name="password" required minlength="6" autofocus class="w-full px-4 py-3 rounded-xl bg-white border border-slate-300 text-base focus:border-blue-700 outline-none">
            </div>
            <div>
                <label class="block text-sm font-semibold text-slate-700 mb-1.5">Ulangi Kata Sandi Baru</label>
                <input type="password" name="password_confirmation" required minlength="6" class="w-full px-4 py-3 rounded-xl bg-white border border-slate-300 text-base focus:border-blue-700 outline-none">
            </div>
            <button type="submit" class="w-full py-3 rounded-xl bg-blue-700 hover:bg-blue-800 text-white font-semibold text-base transition">
                Simpan Kata Sandi
            </button>
        </form>
    </div>
</body>
</html>
