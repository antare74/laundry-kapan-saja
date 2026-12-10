<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | KapanSaja Laundry</title>
    <meta name="description" content="@yield('description')">
    <link rel="canonical" href="{{ url()->current() }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-[#F7F9FC] text-slate-900 antialiased" style="font-family: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif;">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex h-16 max-w-3xl items-center justify-between px-5">
            <a href="{{ route('landing') }}" class="flex items-center gap-2.5">
                <span class="grid size-9 place-items-center rounded-xl bg-blue-700 text-xs font-bold text-white">KS</span>
                <span class="text-[15px] font-bold tracking-tight">KapanSaja Laundry</span>
            </a>
            <nav class="flex gap-5 text-sm font-medium text-slate-600">
                <a href="{{ route('legal.terms') }}" class="hover:text-blue-700">Syarat</a>
                <a href="{{ route('legal.privacy') }}" class="hover:text-blue-700">Privasi</a>
            </nav>
        </div>
    </header>

    <main class="mx-auto max-w-3xl px-5 py-10 sm:py-14">
        <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">@yield('heading')</h1>
        <p class="mt-2 text-sm text-slate-500">Berlaku sejak 10 Desember 2026</p>

        <div class="mt-8 space-y-8 text-[15px] leading-relaxed text-slate-700 [&_h2]:mb-2 [&_h2]:text-lg [&_h2]:font-semibold [&_h2]:text-slate-900 [&_ul]:mt-2 [&_ul]:list-disc [&_ul]:space-y-1 [&_ul]:pl-5 [&_a]:text-blue-700 [&_a]:underline">
            @yield('content')
        </div>

        <p class="mt-12 border-t border-slate-200 pt-6 text-sm text-slate-500">
            Pertanyaan tentang halaman ini? Hubungi <a href="mailto:{{ config('app.support_email') }}" class="text-blue-700 underline">{{ config('app.support_email') }}</a>.
        </p>
    </main>
    @include('partials.analytics')
    @include('partials.meta-pixel')
    @include('partials.crisp')
</body>
</html>
