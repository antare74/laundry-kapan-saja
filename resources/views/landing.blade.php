<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="KapanSaja Laundry (laundry.kapansaja.com): sistem kasir, kontrol cucian, absensi GPS 300m, dan rekap gaji laundry UMKM dalam satu layar desktop.">
    <meta name="theme-color" content="#F7F9FC">
    <title>KapanSaja Laundry, Kasir dan Operasional Laundry dalam Satu Layar</title>
    <link rel="canonical" href="{{ route('landing') }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="KapanSaja Laundry">
    <meta property="og:locale" content="id_ID">
    <meta property="og:title" content="KapanSaja Laundry, Kasir dan Operasional Laundry dalam Satu Layar">
    <meta property="og:description" content="Sistem kasir, kontrol cucian, absensi GPS, dan rekap gaji laundry UMKM. Bulan pertama gratis.">
    <meta property="og:url" content="{{ route('landing') }}">
    <meta property="og:image" content="{{ asset('images/workspace-shot.webp') }}">
    <meta name="twitter:card" content="summary_large_image">
    <script type="application/ld+json">{!! json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'SoftwareApplication',
        'name' => 'KapanSaja Laundry',
        'url' => route('landing'),
        'applicationCategory' => 'BusinessApplication',
        'operatingSystem' => 'Web',
        'inLanguage' => 'id',
        'description' => 'Sistem kasir, kontrol cucian, absensi GPS, dan rekap gaji untuk laundry UMKM.',
        'image' => asset('images/workspace-shot.webp'),
        'offers' => ['@type' => 'Offer', 'price' => '100000', 'priceCurrency' => 'IDR', 'url' => route('landing').'#harga'],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-[#F7F9FC] text-slate-900 antialiased selection:bg-blue-700 selection:text-white dark:bg-[#0C1426] dark:text-slate-100 dark:selection:bg-blue-600">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-xl focus:bg-blue-700 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white">Lewati ke konten</a>

    <header class="sticky top-0 z-30 border-b border-slate-200/80 bg-[#F7F9FC]/90 backdrop-blur-md dark:border-white/10 dark:bg-[#0C1426]/90">
        <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-6 px-5 sm:px-8">
            <a href="{{ route('landing') }}" class="flex items-center gap-2.5" aria-label="KapanSaja Laundry, beranda">
                <span class="grid size-9 place-items-center rounded-xl bg-blue-700 text-xs font-bold tracking-tight text-white shadow-[0_8px_18px_-8px_rgba(29,78,216,0.9)]">KS</span>
                <span class="flex flex-col leading-tight">
                    <span class="text-[15px] font-bold tracking-tight">KapanSaja Laundry</span>
                    <span class="font-mono text-[10px] text-slate-500 dark:text-slate-400">laundry.kapansaja.com</span>
                </span>
            </a>

            <nav aria-label="Navigasi utama" class="hidden items-center gap-7 text-sm font-medium text-slate-600 lg:flex dark:text-slate-300">
                <a href="#modul" class="rounded-md transition hover:text-blue-700 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-600 dark:hover:text-blue-400">Modul</a>
                <a href="#cara" class="rounded-md transition hover:text-blue-700 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-600 dark:hover:text-blue-400">Alur Cucian</a>
                <a href="#harga" class="rounded-md transition hover:text-blue-700 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-600 dark:hover:text-blue-400">Harga</a>
            </nav>

            <div class="flex items-center gap-2">
                @auth
                    <a href="{{ route('workspace') }}" class="hidden rounded-xl px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 sm:inline-flex dark:text-slate-200 dark:hover:bg-white/10">Buka Aplikasi</a>
                @else
                    <a href="{{ route('login') }}" class="hidden rounded-xl px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 sm:inline-flex dark:text-slate-200 dark:hover:bg-white/10">Masuk</a>
                @endauth
                <a href="{{ route('demo') }}" class="hidden rounded-xl px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 md:inline-flex dark:text-slate-200 dark:hover:bg-white/10">Lihat Simulasi</a>
                <a href="{{ route('register') }}" class="hidden rounded-xl bg-blue-700 px-4 py-2 text-sm font-semibold text-white transition hover:-translate-y-0.5 hover:bg-blue-800 active:translate-y-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 sm:inline-flex">Coba Gratis 30 Hari</a>
                <details class="relative lg:hidden">
                    <summary class="grid size-10 cursor-pointer list-none place-items-center rounded-xl border border-slate-200 bg-white transition hover:border-blue-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 dark:border-white/15 dark:bg-white/5 [&::-webkit-details-marker]:hidden" aria-label="Buka menu">
                        <span class="flex w-4 flex-col gap-[3px]" aria-hidden="true">
                            <span class="h-0.5 w-full rounded bg-slate-700 dark:bg-slate-200"></span>
                            <span class="h-0.5 w-full rounded bg-slate-700 dark:bg-slate-200"></span>
                            <span class="h-0.5 w-full rounded bg-slate-700 dark:bg-slate-200"></span>
                        </span>
                    </summary>
                    <nav aria-label="Navigasi seluler" class="absolute right-0 top-12 w-56 rounded-xl border border-slate-200 bg-white p-2 text-sm font-medium text-slate-700 shadow-xl dark:border-white/10 dark:bg-[#16223A] dark:text-slate-200">
                        <a href="#modul" class="block rounded-lg px-3 py-2 transition hover:bg-slate-50 dark:hover:bg-white/5">Modul</a>
                        <a href="#cara" class="block rounded-lg px-3 py-2 transition hover:bg-slate-50 dark:hover:bg-white/5">Alur Cucian</a>
                        <a href="#harga" class="block rounded-lg px-3 py-2 transition hover:bg-slate-50 dark:hover:bg-white/5">Harga</a>
                        @auth
                            <a href="{{ route('workspace') }}" class="block rounded-lg px-3 py-2 transition hover:bg-slate-50 dark:hover:bg-white/5">Buka Aplikasi</a>
                        @else
                            <a href="{{ route('login') }}" class="block rounded-lg px-3 py-2 transition hover:bg-slate-50 dark:hover:bg-white/5">Masuk</a>
                        @endauth
                        <a href="{{ route('demo') }}" class="block rounded-lg px-3 py-2 transition hover:bg-slate-50 dark:hover:bg-white/5">Lihat Simulasi</a>
                        <a href="{{ route('register') }}" class="mt-1 block rounded-lg bg-blue-700 px-3 py-2 text-center font-semibold text-white transition hover:bg-blue-800">Coba Gratis 30 Hari</a>
                    </nav>
                </details>
            </div>
        </div>
    </header>

    <main id="main">
        <section class="relative overflow-hidden px-5 pb-14 pt-12 sm:px-8 lg:pb-20 lg:pt-16">
            <div class="mx-auto grid max-w-7xl items-center gap-8 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:gap-4">
                <div class="relative z-10 max-w-xl">
                    <p class="reveal-up text-[11px] font-semibold uppercase tracking-[0.16em] text-blue-700 dark:text-blue-400">Kasir dan pelacak cucian untuk laundry UMKM</p>
                    <h1 class="reveal-up mt-5 text-[38px] font-bold leading-[1.08] tracking-[-0.035em] sm:text-[46px]" style="--delay: 80ms">Cegah cucian tertukar, dari nota sampai rak.</h1>
                    <p class="reveal-up mt-5 max-w-[52ch] text-[15px] leading-relaxed text-slate-600 sm:text-base dark:text-slate-300" style="--delay: 160ms">Nota, tahap cuci dan setrika, nomor rak, dan tautan pelacakan di WhatsApp tercatat dalam satu alur. Pelanggan cek sendiri, kasir baru pun langsung paham.</p>
                    <div class="reveal-up mt-8 flex flex-wrap items-center gap-3" style="--delay: 240ms">
                        <a href="{{ route('register') }}" class="inline-flex items-center justify-center rounded-xl bg-blue-700 px-5 py-3 text-sm font-semibold text-white shadow-[0_14px_30px_-14px_rgba(29,78,216,0.9)] transition hover:-translate-y-0.5 hover:bg-blue-800 active:translate-y-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">Coba Gratis 30 Hari</a>
                        <a href="{{ route('demo') }}" class="inline-flex items-center justify-center rounded-xl border border-slate-300 bg-white px-5 py-3 text-sm font-semibold text-slate-800 transition hover:-translate-y-0.5 hover:bg-slate-50 active:translate-y-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 dark:border-white/15 dark:bg-white/5 dark:text-slate-100 dark:hover:bg-white/10">Lihat Simulasi</a>
                    </div>
                    <p class="reveal-up mt-3 text-xs text-slate-500 dark:text-slate-400" style="--delay: 300ms">Bulan pertama gratis untuk 3 cabang. Tanpa kartu kredit.</p>
                </div>

                <div class="hero-scene relative h-[360px] sm:h-[480px] lg:h-[560px]" id="hero-scene">
                    <div class="scene-grid absolute inset-3 rounded-[28px]" aria-hidden="true"></div>
                    <div class="scene-ground absolute bottom-8 left-1/2 h-24 w-4/5 -translate-x-1/2" aria-hidden="true"></div>
                    <div class="scene-stage absolute inset-0 flex items-center justify-center">
                        <div class="relative w-[106%] max-w-[780px]">
                            <figure class="scene-window overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-white/10 dark:bg-slate-900">
                                <div class="flex h-9 items-center gap-1.5 border-b border-slate-200 bg-slate-50 px-3.5 dark:border-white/10 dark:bg-slate-800">
                                    <span class="size-2 rounded-full bg-rose-400" aria-hidden="true"></span>
                                    <span class="size-2 rounded-full bg-amber-400" aria-hidden="true"></span>
                                    <span class="size-2 rounded-full bg-emerald-400" aria-hidden="true"></span>
                                    <figcaption class="ml-2 truncate font-mono text-[10px] text-slate-500 dark:text-slate-400">KapanSaja Laundry, laundry.kapansaja.com</figcaption>
                                </div>
                                <img src="{{ asset('images/workspace-shot.webp') }}" alt="Tampilan beranda KapanSaja Laundry dengan delapan modul operasional laundry" width="1000" height="667" fetchpriority="high" class="block w-full">
                            </figure>

                            <figure class="scene-tile float-gentle absolute -bottom-8 left-0 hidden w-[62%] overflow-hidden rounded-xl border border-slate-200 bg-white sm:block dark:border-white/10 dark:bg-slate-900">
                                <div class="flex h-8 items-center justify-between border-b border-slate-200 bg-slate-50 px-3 dark:border-white/10 dark:bg-slate-800">
                                    <figcaption class="font-mono text-[10px] font-semibold text-slate-700 dark:text-slate-200">Terima Cucian</figcaption>
                                    <span class="font-mono text-[10px] font-semibold text-blue-700 dark:text-blue-400">Rp 24.000</span>
                                </div>
                                <img src="{{ asset('images/pos-shot.webp') }}" alt="Jendela kasir KapanSaja Laundry saat membuat nota cucian" width="1000" height="518" loading="lazy" class="block w-full">
                            </figure>

                            <div class="scene-chip absolute -top-3 right-3 hidden items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 sm:flex dark:border-white/10 dark:bg-slate-900" aria-hidden="true">
                                <span class="size-2 rounded-full bg-blue-600"></span>
                                <span class="font-mono text-[10px] font-medium text-slate-700 dark:text-slate-200">INV-TBT-261101 · Rak A-02</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section aria-label="Ringkasan fitur laundry" class="border-y border-slate-200 bg-white/60 px-5 py-7 sm:px-8 dark:border-white/10 dark:bg-white/[0.02]">
            <div class="mx-auto grid max-w-7xl gap-6 sm:grid-cols-3 sm:gap-0">
                <div class="sm:border-r sm:border-slate-200 dark:border-white/10 sm:px-6 sm:first:pl-0">
                    <p class="text-xl font-semibold tracking-tight sm:text-2xl">Kiloan, pcs & meteran</p>
                    <p class="mt-1.5 text-sm text-slate-600 dark:text-slate-300">Sesuai jenis layanan laundry Anda</p>
                </div>
                <div class="sm:border-r sm:border-slate-200 dark:border-white/10 sm:px-6">
                    <p class="text-xl font-semibold tracking-tight sm:text-2xl">Rak bernomor</p>
                    <p class="mt-1.5 text-sm text-slate-600 dark:text-slate-300">Posisi setiap cucian tercatat jelas</p>
                </div>
                <div class="sm:px-6">
                    <p class="text-xl font-semibold tracking-tight sm:text-2xl">Nota WA + tracking</p>
                    <p class="mt-1.5 text-sm text-slate-600 dark:text-slate-300">Pelanggan pantau cucian tanpa install</p>
                </div>
            </div>
        </section>

        <section id="modul" class="scroll-mt-20 px-5 py-14 sm:px-8 lg:py-20">
            <div class="mx-auto max-w-7xl">
                <h2 class="max-w-2xl text-3xl font-bold tracking-[-0.03em] sm:text-4xl">Fitur laundry yang bikin cucian tidak tertukar.</h2>
                <p class="mt-3 max-w-2xl text-base leading-relaxed text-slate-600 dark:text-slate-300">Dari nota masuk sampai pelanggan membawa pulang, tiap cucian punya status dan posisi yang jelas di laundry.kapansaja.com.</p>

                <div class="mt-8 grid gap-5 lg:grid-cols-12">
                    <article class="relative flex flex-col justify-between overflow-hidden rounded-2xl bg-[#12203B] p-6 text-white sm:p-8 lg:col-span-7 lg:row-span-2">
                        <div class="relative z-10 max-w-lg">
                            <p class="text-xs font-semibold uppercase tracking-wider text-blue-300">Satu alur cucian</p>
                            <h3 class="mt-2.5 text-2xl font-semibold tracking-tight sm:text-3xl">Dari nota sampai rak, semua tercatat.</h3>
                            <p class="mt-2.5 text-[15px] leading-relaxed text-slate-300">Kasir, produksi, dan kurir melihat status yang sama, sehingga tidak ada cucian yang kehilangan jejak.</p>
                        </div>
                        <img src="{{ asset('images/workspace-shot.webp') }}" alt="Beranda KapanSaja Laundry dengan modul-modul operasional laundry" width="1000" height="667" loading="lazy" class="relative z-10 mt-6 max-h-72 w-full rounded-xl border border-white/10 object-cover object-top shadow-2xl">
                    </article>

                    <article class="rounded-2xl border border-slate-200 bg-white p-6 sm:p-7 lg:col-span-5 dark:border-white/10 dark:bg-white/[0.03]">
                        <p class="font-mono text-xs font-semibold text-blue-700 dark:text-blue-400">01 TERIMA CUCIAN</p>
                        <h3 class="mt-2.5 text-xl font-semibold tracking-tight">Kiloan, satuan, sampai karpet</h3>
                        <p class="mt-2 text-[15px] leading-relaxed text-slate-600 dark:text-slate-300">Jumlah potong wajib diisi, karpet meteran dihitung otomatis, alergi parfum pelanggan tersimpan.</p>
                    </article>

                    <article class="rounded-2xl border border-blue-100 bg-blue-50/70 p-6 sm:p-7 lg:col-span-5 dark:border-blue-400/15 dark:bg-blue-400/[0.06]">
                        <p class="font-mono text-xs font-semibold text-blue-700 dark:text-blue-400">02 CUCI DAN SETRIKA</p>
                        <h3 class="mt-2.5 text-xl font-semibold tracking-tight">Status tiap tahap terlihat</h3>
                        <p class="mt-2 text-[15px] leading-relaxed text-slate-600 dark:text-slate-300">Dicuci, disetrika, masuk rak, lalu siap ambil. Semua diperbarui dari jendela produksi.</p>
                    </article>

                    <article class="rounded-2xl border border-slate-200 bg-white p-6 sm:p-7 lg:col-span-6 dark:border-white/10 dark:bg-white/[0.03]">
                        <p class="font-mono text-xs font-semibold text-blue-700 dark:text-blue-400">03 RAK DAN PENGAMBILAN</p>
                        <h3 class="mt-2.5 text-xl font-semibold tracking-tight">Cucian mudah dicari</h3>
                        <p class="mt-2 text-[15px] leading-relaxed text-slate-600 dark:text-slate-300">Nomor rak tercatat di nota, pembayaran dilakukan saat ambil, struk bisa langsung dicetak.</p>
                    </article>

                    <article class="rounded-2xl border border-slate-200 bg-slate-100/70 p-6 sm:p-7 lg:col-span-6 dark:border-white/10 dark:bg-white/[0.05]">
                        <p class="font-mono text-xs font-semibold text-blue-700 dark:text-blue-400">04 NOTA DAN ANTAR JEMPUT</p>
                        <h3 class="mt-2.5 text-xl font-semibold tracking-tight">Pelanggan ikut memantau</h3>
                        <p class="mt-2 text-[15px] leading-relaxed text-slate-600 dark:text-slate-300">Nota digital lewat WhatsApp, tugas kurir jelas, dan pelanggan bisa cek posisi cucian kapan saja.</p>
                    </article>
                </div>
                <p class="mt-5 text-sm text-slate-500 dark:text-slate-400">Di balik layar: shift, absen GPS, rekap gaji, dan biaya operasional cabang tetap tercatat rapi.</p>
            </div>
        </section>

        <section id="cara" class="scroll-mt-20 border-y border-slate-200 px-5 py-14 sm:px-8 lg:py-20 dark:border-white/10">
            <div class="mx-auto max-w-7xl">
                <div class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
                    <div class="max-w-2xl">
                        <h2 class="text-3xl font-bold tracking-[-0.03em] sm:text-4xl">Ikuti cuciannya, lihat tampilannya.</h2>
                        <p class="mt-3 text-base leading-relaxed text-slate-600 dark:text-slate-300">Dari nota masuk, pengambilan di rak, sampai tracking yang dikirim ke pelanggan.</p>
                    </div>
                    <a href="{{ route('demo') }}" class="inline-flex shrink-0 items-center gap-2 rounded-xl border border-slate-300 px-5 py-3 text-sm font-semibold text-slate-800 transition hover:-translate-y-0.5 hover:bg-slate-50 active:translate-y-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 dark:border-white/15 dark:text-slate-100 dark:hover:bg-white/5">Lihat Simulasi</a>
                </div>

                <div class="mt-8 grid gap-5 lg:grid-cols-[minmax(0,4fr)_minmax(0,8fr)] lg:gap-8" id="tour">
                    <div role="tablist" aria-label="Jelajahi alur cucian" class="flex gap-2 overflow-x-auto pb-2 lg:flex-col lg:gap-3 lg:overflow-visible lg:pb-0">
                        <button type="button" role="tab" id="tab-kasir" aria-controls="tour-panel" aria-selected="true" data-tour="kasir" class="tour-tab min-w-56 rounded-xl border border-slate-200 bg-white px-5 py-4 text-left transition hover:border-blue-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 lg:min-w-0 dark:border-white/10 dark:bg-white/[0.03] aria-selected:border-blue-700 aria-selected:bg-blue-50 dark:aria-selected:bg-blue-500/10">
                            <span class="font-mono text-xs font-semibold text-blue-700 dark:text-blue-400">01</span>
                            <span class="mt-1 block text-base font-semibold">Terima cucian & nota</span>
                            <span class="mt-1 block text-sm text-slate-600 dark:text-slate-300">Kiloan, pcs, karpet, dan alergi.</span>
                        </button>
                        <button type="button" role="tab" id="tab-bayar" aria-controls="tour-panel" aria-selected="false" data-tour="bayar" tabindex="-1" class="tour-tab min-w-56 rounded-xl border border-slate-200 bg-white px-5 py-4 text-left transition hover:border-blue-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 lg:min-w-0 dark:border-white/10 dark:bg-white/[0.03] aria-selected:border-blue-700 aria-selected:bg-blue-50 dark:aria-selected:bg-blue-500/10">
                            <span class="font-mono text-xs font-semibold text-blue-700 dark:text-blue-400">02</span>
                            <span class="mt-1 block text-base font-semibold">Ambil & bayar dari rak</span>
                            <span class="mt-1 block text-sm text-slate-600 dark:text-slate-300">Cek posisi rak, lalu lunasi nota.</span>
                        </button>
                        <button type="button" role="tab" id="tab-nota" aria-controls="tour-panel" aria-selected="false" data-tour="nota" tabindex="-1" class="tour-tab min-w-56 rounded-xl border border-slate-200 bg-white px-5 py-4 text-left transition hover:border-blue-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 lg:min-w-0 dark:border-white/10 dark:bg-white/[0.03] aria-selected:border-blue-700 aria-selected:bg-blue-50 dark:aria-selected:bg-blue-500/10">
                            <span class="font-mono text-xs font-semibold text-blue-700 dark:text-blue-400">03</span>
                            <span class="mt-1 block text-base font-semibold">Nota digital & tracking</span>
                            <span class="mt-1 block text-sm text-slate-600 dark:text-slate-300">Pelanggan cek status cuciannya.</span>
                        </button>
                    </div>

                    <div id="tour-panel" role="tabpanel" aria-labelledby="tab-kasir" tabindex="0" class="rounded-2xl border border-slate-200 bg-white p-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 sm:p-5 dark:border-white/10 dark:bg-white/[0.03]">
                        <div class="flex min-h-[260px] items-center justify-center rounded-xl border border-slate-200 bg-slate-50 p-3 sm:min-h-[340px] dark:border-white/10 dark:bg-slate-900">
                            <figure data-tour-figure="kasir" class="w-full overflow-hidden rounded-lg shadow-sm">
                                <img src="{{ asset('images/pos-shot.webp') }}" alt="Jendela Terima Cucian KapanSaja Laundry dengan paket layanan dan ringkasan nota" width="1000" height="518" class="block w-full">
                            </figure>
                            <figure data-tour-figure="bayar" hidden class="w-full overflow-hidden rounded-lg shadow-sm">
                                <img src="{{ asset('images/bayar-shot.webp') }}" alt="Daftar cucian siap diambil KapanSaja Laundry dengan nomor rak dan tombol pelunasan" width="1000" height="364" class="block w-full">
                            </figure>
                            <figure data-tour-figure="nota" hidden class="w-[220px] overflow-hidden rounded-xl shadow-lg sm:w-[260px]">
                                <img src="{{ asset('images/nota-shot.webp') }}" alt="Nota digital KapanSaja Laundry dengan status pengerjaan, lokasi rak, dan tautan WhatsApp" width="600" height="1172" class="block w-full">
                            </figure>
                        </div>
                        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 px-1">
                            <div class="max-w-lg">
                                <h3 id="tour-title" class="text-base font-semibold tracking-tight">Terima cucian & nota</h3>
                                <p id="tour-copy" class="mt-1 text-sm leading-relaxed text-slate-600 dark:text-slate-300">Jumlah potong, parfum, dan alergi pelanggan masuk sekali saat nota dibuat.</p>
                            </div>
                            <a href="{{ route('register') }}" class="group inline-flex items-center gap-2 rounded-xl bg-blue-700 px-5 py-3 text-sm font-semibold text-white transition hover:-translate-y-0.5 hover:bg-blue-800 active:translate-y-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">Coba Gratis 30 Hari</a>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section id="harga" class="scroll-mt-20 px-5 py-14 sm:px-8 lg:py-20">
            <div class="mx-auto grid max-w-7xl gap-8 lg:grid-cols-12 lg:items-start" id="pricing" data-tier="umkm">
                <div class="lg:col-span-5">
                    <h2 class="text-3xl font-bold tracking-[-0.03em] sm:text-4xl">Biaya jelas, tanpa potongan per nota.</h2>
                    <p class="mt-3 text-base leading-relaxed text-slate-600 dark:text-slate-300">Bulan pertama gratis penuh untuk mencoba di toko Anda. Tanpa biaya aktivasi.</p>

                    <fieldset class="mt-7">
                        <legend class="text-sm font-semibold">Jumlah cabang yang Anda kelola</legend>
                        <div class="mt-3 inline-flex flex-wrap gap-1 rounded-xl border border-slate-200 bg-white p-1.5 dark:border-white/10 dark:bg-white/5">
                            <label class="cursor-pointer">
                                <input type="radio" name="tier" value="umkm" checked class="peer sr-only">
                                <span class="block rounded-lg px-4 py-2.5 text-sm font-semibold text-slate-600 transition peer-checked:bg-blue-700 peer-checked:text-white peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-blue-600 dark:text-slate-300">1 sampai 3 cabang</span>
                            </label>
                            <label class="cursor-pointer">
                                <input type="radio" name="tier" value="multi" class="peer sr-only">
                                <span class="block rounded-lg px-4 py-2.5 text-sm font-semibold text-slate-600 transition peer-checked:bg-blue-700 peer-checked:text-white peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-blue-600 dark:text-slate-300">4 sampai 15 cabang</span>
                            </label>
                        </div>
                    </fieldset>

                    <div class="mt-7 space-y-2.5 border-t border-slate-200 pt-5 text-sm text-slate-600 dark:border-white/10 dark:text-slate-300">
                        <p>Bisa diakses langsung di <strong>laundry.kapansaja.com</strong> dari HP maupun desktop kasir.</p>
                        <p>Semua staf dan role kasir, produksi, maupun kurir tanpa biaya tambahan per akun.</p>
                        <p>Rincian menyesuaikan jumlah cabang yang dipilih. Tanpa biaya aktivasi.</p>
                    </div>
                </div>

                <div class="lg:col-span-7">
                    <article class="rounded-2xl bg-[#12203B] p-8 text-white shadow-[0_34px_70px_-34px_rgba(15,23,42,0.7)]">
                        <div class="flex items-start justify-between gap-4">
                            <span id="plan-name" class="text-sm font-semibold text-blue-300">Standar UMKM</span>
                            <span id="plan-badge" class="rounded-full bg-white/10 px-3 py-1 text-xs font-medium">Bulan pertama gratis</span>
                        </div>
                        <p class="mt-5 flex items-baseline gap-2" aria-live="polite">
                            <span id="plan-price" class="font-mono text-4xl font-semibold tracking-tight sm:text-5xl">Rp 100.000</span>
                            <span class="text-base text-slate-300">/ bulan</span>
                        </p>
                        <p id="plan-note" class="mt-2 text-[15px] text-slate-300">Sudah termasuk 3 cabang pertama. Atau Rp 1.000.000/tahun, hemat 2 bulan.</p>
                        <ul id="plan-features-umkm" class="mt-6 space-y-3.5 border-t border-white/10 pt-6 text-[15px] text-slate-200">
                            <li>Nota kiloan, satuan, karpet meteran, dan express 6 jam</li>
                            <li>Catatan alergi parfum dan jumlah potong per cucian</li>
                            <li>Posisi rak, tahap cuci, dan nota digital WhatsApp</li>
                            <li>Antar-jemput kurir dan struk thermal 58mm/80mm</li>
                        </ul>
                        <ul id="plan-features-multi" hidden class="mt-6 space-y-3.5 border-t border-white/10 pt-6 text-[15px] text-slate-200">
                            <li>Semua alur cucian di 4 sampai 15 cabang dalam satu akun</li>
                            <li>Laporan cucian dan penjualan konsolidasi lintas cabang</li>
                            <li>Member deposit dan pelanggan korporat lintas cabang</li>
                            <li>Stok deterjen dan parfum pusat tetap terpantau</li>
                        </ul>
                        <a href="{{ route('register') }}" class="group mt-8 flex items-center justify-center gap-2 rounded-xl bg-white px-5 py-3.5 text-base font-semibold text-[#12203B] transition hover:-translate-y-0.5 active:translate-y-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Coba Gratis 30 Hari</a>
                    </article>
                </div>
            </div>
        </section>

        <section id="faq" class="scroll-mt-20 border-t border-slate-200 px-5 py-14 sm:px-8 lg:py-20 dark:border-white/10">
            <div class="mx-auto max-w-4xl">
                <h2 class="text-3xl font-bold tracking-[-0.03em] sm:text-4xl">Pertanyaan sebelum mulai.</h2>
                <div class="mt-8 divide-y divide-slate-200 dark:divide-white/10">
                    <details class="faq-item py-5">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-6 text-left text-base font-semibold focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-600 [&::-webkit-details-marker]:hidden">Apakah perlu kartu kredit untuk mencoba?<span class="faq-icon grid size-8 shrink-0 place-items-center rounded-full border border-slate-200 text-base font-normal text-slate-600 dark:border-white/15 dark:text-slate-300" aria-hidden="true">+</span></summary>
                        <p class="mt-3 pr-10 text-[15px] leading-relaxed text-slate-600 dark:text-slate-300">Tidak. Bulan pertama gratis penuh, termasuk 3 cabang pertama. Anda bisa pakai aplikasinya dulu sebelum memutuskan berlangganan.</p>
                    </details>
                    <details class="faq-item py-5">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-6 text-left text-base font-semibold focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-600 [&::-webkit-details-marker]:hidden">Bagaimana cucian agar tidak tertukar di rak?<span class="faq-icon grid size-8 shrink-0 place-items-center rounded-full border border-slate-200 text-base font-normal text-slate-600 dark:border-white/15 dark:text-slate-300" aria-hidden="true">+</span></summary>
                        <p class="mt-3 pr-10 text-[15px] leading-relaxed text-slate-600 dark:text-slate-300">Setiap nota mencatat jumlah potong dan nomor rak. Status cuci, setrika, dan pengambilan ikut terakhir sehingga mudah dicek.</p>
                    </details>
                    <details class="faq-item py-5">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-6 text-left text-base font-semibold focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-600 [&::-webkit-details-marker]:hidden">Bisa untuk karpet meteran dan kilat express?<span class="faq-icon grid size-8 shrink-0 place-items-center rounded-full border border-slate-200 text-base font-normal text-slate-600 dark:border-white/15 dark:text-slate-300" aria-hidden="true">+</span></summary>
                        <p class="mt-3 pr-10 text-[15px] leading-relaxed text-slate-600 dark:text-slate-300">Bisa. Pilih paket kiloan, satuan, karpet meteran, atau kilat 6 jam; harga dan estimasi selesai dihitung otomatis.</p>
                    </details>
                    <details class="faq-item py-5">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-6 text-left text-base font-semibold focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-600 [&::-webkit-details-marker]:hidden">Apakah pelanggan bisa memantau cuciannya?<span class="faq-icon grid size-8 shrink-0 place-items-center rounded-full border border-slate-200 text-base font-normal text-slate-600 dark:border-white/15 dark:text-slate-300" aria-hidden="true">+</span></summary>
                        <p class="mt-3 pr-10 text-[15px] leading-relaxed text-slate-600 dark:text-slate-300">Ya. Setiap nota digital punya tautan pelacakan, sehingga pelanggan bisa melihat posisi cucian tanpa perlu install aplikasi.</p>
                    </details>
                </div>

                <div class="mt-10 flex flex-col gap-5 rounded-2xl bg-blue-50 p-7 sm:flex-row sm:items-center sm:justify-between dark:bg-blue-500/10">
                    <div>
                        <h3 class="text-lg font-semibold tracking-tight">Siap coba di toko Anda?</h3>
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">Gratis bulan pertama, tanpa kartu kredit, tanpa biaya aktivasi.</p>
                    </div>
                    <a href="{{ route('register') }}" class="group inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-blue-700 px-5 py-3.5 text-sm font-semibold text-white transition hover:-translate-y-0.5 hover:bg-blue-800 active:translate-y-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">Coba Gratis 30 Hari</a>
                </div>
            </div>
        </section>
    </main>

    <footer class="border-t border-slate-200 px-5 py-10 sm:px-8 dark:border-white/10">
        <div class="mx-auto flex max-w-7xl flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-2.5">
                <span class="grid size-9 place-items-center rounded-xl bg-blue-700 text-xs font-bold text-white">KS</span>
                <div>
                    <span class="block text-sm font-bold tracking-tight">KapanSaja Laundry</span>
                    <span class="block text-xs text-slate-500 dark:text-slate-400">laundry.kapansaja.com · bagian dari kapansaja.com</span>
                </div>
            </div>
            <nav aria-label="Tautan footer" class="flex flex-wrap gap-5 text-sm font-medium text-slate-600 dark:text-slate-300">
                <a href="#modul" class="transition hover:text-blue-700 dark:hover:text-blue-400">Modul</a>
                <a href="#cara" class="transition hover:text-blue-700 dark:hover:text-blue-400">Alur Cucian</a>
                <a href="#harga" class="transition hover:text-blue-700 dark:hover:text-blue-400">Harga</a>
                <a href="mailto:{{ config('app.support_email') }}" class="transition hover:text-blue-700 dark:hover:text-blue-400">{{ config('app.support_email') }}</a>
                <a href="#faq" class="transition hover:text-blue-700 dark:hover:text-blue-400">Tanya & Jawab</a>
                @auth
                    <a href="{{ route('workspace') }}" class="transition hover:text-blue-700 dark:hover:text-blue-400">Buka Aplikasi</a>
                @else
                    <a href="{{ route('login') }}" class="transition hover:text-blue-700 dark:hover:text-blue-400">Masuk</a>
                @endauth
                <a href="{{ route('demo') }}" class="transition hover:text-blue-700 dark:hover:text-blue-400">Simulasi</a>
                <a href="{{ route('legal.terms') }}" class="transition hover:text-blue-700 dark:hover:text-blue-400">Syarat</a>
                <a href="{{ route('legal.privacy') }}" class="transition hover:text-blue-700 dark:hover:text-blue-400">Privasi</a>
            </nav>
        </div>
        <p class="mx-auto mt-8 max-w-7xl text-xs text-slate-500 dark:text-slate-400">© {{ date('Y') }} KapanSaja Laundry (kapansaja.com). Dibuat untuk laundry yang ingin rapi tanpa kerja ekstra.</p>
    </footer>

    <script>
        const heroScene = document.getElementById('hero-scene');
        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
        if (heroScene && !reduceMotion.matches) {
            const stage = heroScene.querySelector('.scene-stage');
            heroScene.addEventListener('pointermove', (event) => {
                const bounds = heroScene.getBoundingClientRect();
                const x = (event.clientX - bounds.left) / bounds.width - 0.5;
                const y = (event.clientY - bounds.top) / bounds.height - 0.5;
                stage.style.setProperty('--scene-y', `${-13 + x * 8}deg`);
                stage.style.setProperty('--scene-x', `${6 - y * 6}deg`);
            });
            heroScene.addEventListener('pointerleave', () => {
                stage.style.removeProperty('--scene-y');
                stage.style.removeProperty('--scene-x');
            });
        }

        const tour = document.getElementById('tour');
        const tourTabs = tour ? Array.from(tour.querySelectorAll('[role="tab"]')) : [];
        const tourDetails = {
            kasir: {
                title: 'Terima cucian & nota',
                copy: 'Jumlah potong, parfum, dan alergi pelanggan masuk sekali saat nota dibuat.'
            },
            bayar: {
                title: 'Ambil & bayar dari rak',
                copy: 'Cari nota berdasarkan nama atau nomor rak, lalu selesaikan pembayaran saat cucian diambil.'
            },
            nota: {
                title: 'Nota digital & tracking',
                copy: 'Pelanggan menerima nota WhatsApp dengan status pengerjaan, posisi rak, estimasi selesai, dan kondisi cucian.'
            }
        };

        function selectTour(key) {
            const detail = tourDetails[key];
            tourTabs.forEach((tab) => {
                const active = tab.dataset.tour === key;
                tab.setAttribute('aria-selected', String(active));
                tab.tabIndex = active ? 0 : -1;
                if (active) {
                    document.getElementById('tour-panel').setAttribute('aria-labelledby', tab.id);
                }
            });
            const figures = tour.querySelectorAll('[data-tour-figure]');
            figures.forEach((figure) => {
                figure.hidden = figure.dataset.tourFigure !== key;
            });
            document.getElementById('tour-title').textContent = detail.title;
            document.getElementById('tour-copy').textContent = detail.copy;
            const activeFigure = tour.querySelector(`[data-tour-figure="${key}"]`);
            if (!reduceMotion.matches && activeFigure) {
                activeFigure.animate(
                    [{ opacity: 0.35, transform: 'scale(0.99)' }, { opacity: 1, transform: 'scale(1)' }],
                    { duration: 260, easing: 'ease-out' }
                );
            }
        }

        tourTabs.forEach((tab, index) => {
            tab.addEventListener('click', () => selectTour(tab.dataset.tour));
            tab.addEventListener('keydown', (event) => {
                const direction = ['ArrowDown', 'ArrowRight'].includes(event.key) ? 1 : ['ArrowUp', 'ArrowLeft'].includes(event.key) ? -1 : 0;
                if (!direction) {
                    return;
                }
                event.preventDefault();
                const nextTab = tourTabs[(index + direction + tourTabs.length) % tourTabs.length];
                nextTab.focus();
                selectTour(nextTab.dataset.tour);
            });
        });

        const pricing = document.getElementById('pricing');
        const plans = {
            umkm: {
                name: 'Standar UMKM',
                badge: 'Bulan pertama gratis',
                price: 'Rp 100.000',
                note: 'Sudah termasuk 3 cabang pertama. Atau Rp 1.000.000/tahun, hemat 2 bulan.'
            },
            multi: {
                name: 'Multi-Cabang',
                badge: '4 sampai 15 outlet',
                price: 'Rp 500.000',
                note: 'Untuk jaringan laundry dengan lebih dari 3 cabang aktif.'
            }
        };

        function renderPlan(tier) {
            const plan = plans[tier];
            pricing.dataset.tier = tier;
            document.getElementById('plan-name').textContent = plan.name;
            document.getElementById('plan-badge').textContent = plan.badge;
            document.getElementById('plan-price').textContent = plan.price;
            document.getElementById('plan-note').textContent = plan.note;
            document.getElementById('plan-features-umkm').hidden = tier !== 'umkm';
            document.getElementById('plan-features-multi').hidden = tier !== 'multi';
        }

        if (pricing) {
            pricing.querySelectorAll('input[name="tier"]').forEach((input) => {
                input.addEventListener('change', () => {
                    if (input.checked) {
                        renderPlan(input.value);
                    }
                });
            });
        }
    </script>
    @include('partials.analytics')
    @include('partials.meta-pixel')
    @include('partials.crisp')
</body>
</html>
