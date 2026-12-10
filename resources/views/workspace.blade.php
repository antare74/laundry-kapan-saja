<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#1d4ed8">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="KapanSaja">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <title>{{ $mode === 'demo' ? 'Simulasi Demo KapanSaja Laundry' : 'KapanSaja Laundry, Ruang Kerja Desktop' }}</title>
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.jsx'])
</head>
<body class="bg-sky-50 text-slate-800 overflow-hidden overscroll-none select-none antialiased" style="font-family: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif;">
    <div id="laundry-desktop-root" data-mode="{{ $mode }}"></div>
    @include('partials.analytics')
    @include('partials.meta-pixel', ['conversionOnly' => true])
    @if (session('just_registered'))
        <script>
            window.trackEvent && window.trackEvent('Daftar Sukses');
            window.metaTrack && window.metaTrack('CompleteRegistration');
        </script>
    @endif
    @include('partials.crisp')
</body>
</html>
