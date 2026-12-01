<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="{{ $tenant->tagline ?: $tenant->name.' — Layanan laundry bersih, wangi tahan lama, dengan pelacakan nota digital.' }}">
    <title>{{ $tenant->name }} — Layanan Laundry</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-[#F7F9FC] text-slate-900 antialiased pb-20 sm:pb-0" style="font-family: 'Plus Jakarta Sans', system-ui, sans-serif;">
@php
    $words = preg_split('/\s+/', trim((string) $tenant->name)) ?: ['L'];
    $initials = strtoupper(mb_substr($words[0], 0, 1).(isset($words[1]) ? mb_substr($words[1], 0, 1) : mb_substr($words[0], 1, 1)));
    $igHandle = $tenant->instagram_handle ? ltrim(trim((string) $tenant->instagram_handle), '@') : null;
    $tagline = $tenant->tagline ?: 'Cucian bersih, rapi, wangi tahan lama, dan terlacak lewat Nota Digital.';
    $about = $tenant->about_text ?: "{$tenant->name} melayani cuci kiloan, satuan, dan perawatan pakaian dengan pilihan parfum lengkap serta proses pengerjaan yang transparan.";
    $operatingHours = $tenant->operating_hours ?: 'Buka Setiap Hari · 07.00 – 21.00 WIB';
@endphp

    <!-- Sticky Header -->
    <header class="sticky top-0 z-30 border-b border-slate-200/80 bg-[#F7F9FC]/95 backdrop-blur-md">
        <div class="mx-auto flex h-14 sm:h-16 max-w-6xl items-center justify-between gap-3 px-4 sm:px-8">
            <a href="#top" class="flex items-center gap-2.5 sm:gap-3 min-w-0">
                <span class="grid size-9 sm:size-10 shrink-0 place-items-center rounded-xl text-xs font-extrabold tracking-tight shadow-sm {{ $palette['avatar'] }}">
                    {{ $initials }}
                </span>
                <span class="min-w-0">
                    <span class="block truncate text-sm sm:text-[15px] font-bold tracking-tight text-slate-900">{{ $tenant->name }}</span>
                    <span class="block truncate text-[11px] text-slate-500">{{ $operatingHours }}</span>
                </span>
            </a>

            <nav aria-label="Navigasi Laundry" class="hidden items-center gap-6 text-sm font-medium text-slate-600 md:flex">
                <a href="#layanan" class="rounded-md px-1 py-1 transition hover:text-slate-900">Layanan &amp; Harga</a>
                <a href="#parfum" class="rounded-md px-1 py-1 transition hover:text-slate-900">Pilihan Parfum</a>
                <a href="#cabang" class="rounded-md px-1 py-1 transition hover:text-slate-900">Cabang &amp; Lokasi</a>
            </nav>

            <div class="flex items-center gap-2 shrink-0">
                @if ($waUrl)
                    <a href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer"
                       class="hidden sm:inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs sm:text-sm font-semibold shadow-md transition hover:-translate-y-0.5 {{ $palette['button'] }}">
                        <span>Chat WhatsApp</span>
                    </a>
                @endif
                <a href="#layanan" class="inline-flex md:hidden items-center rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700">
                    Daftar Harga
                </a>
            </div>
        </div>

        <!-- Mobile Quick Section Pills -->
        <nav aria-label="Navigasi Cepat Seluler" class="flex md:hidden items-center gap-2 overflow-x-auto border-t border-slate-200/70 bg-white/80 px-4 py-2 text-xs font-semibold text-slate-600 no-scrollbar">
            <a href="#layanan" class="shrink-0 rounded-full border border-slate-200 bg-white px-3 py-1 transition active:scale-95">Layanan &amp; Harga</a>
            <a href="#parfum" class="shrink-0 rounded-full border border-slate-200 bg-white px-3 py-1 transition active:scale-95">Pilihan Parfum</a>
            <a href="#cabang" class="shrink-0 rounded-full border border-slate-200 bg-white px-3 py-1 transition active:scale-95">Cabang &amp; Lokasi</a>
            @if ($igHandle)
                <a href="https://instagram.com/{{ $igHandle }}" target="_blank" rel="noopener noreferrer" class="shrink-0 rounded-full border border-slate-200 bg-white px-3 py-1 transition active:scale-95">
                    {{ '@' . $igHandle }}
                </a>
            @endif
        </nav>
    </header>

    <main id="top">
        <!-- Hero Section -->
        <section class="relative overflow-hidden px-4 pb-10 pt-7 sm:px-8 sm:pt-14 lg:pb-18">
            <div class="mx-auto grid max-w-6xl items-center gap-7 lg:grid-cols-[minmax(0,1.2fr)_minmax(0,0.85fr)] lg:gap-10">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center rounded-full border px-3 py-1 text-[11px] font-semibold uppercase tracking-wider {{ $palette['badge'] }}">
                            {{ $branches->count() }} {{ $branches->count() === 1 ? 'Outlet Aktif' : 'Cabang Aktif' }}
                        </span>
                        @if ($ratingAvg !== null)
                            <span class="inline-flex items-center gap-1 rounded-full border border-amber-200 bg-amber-50 px-3 py-1 text-[11px] font-semibold text-amber-800">
                                ★ {{ number_format($ratingAvg, 1) }}/5 ({{ $ratingCount }} ulasan)
                            </span>
                        @endif
                    </div>

                    <h1 class="mt-4 text-3xl font-extrabold leading-[1.12] tracking-tight text-slate-900 sm:mt-5 sm:text-4xl lg:text-5xl">
                        {{ $tenant->name }}
                    </h1>
                    <p class="mt-2.5 text-base font-semibold text-slate-700 sm:mt-3 sm:text-xl">
                        {{ $tagline }}
                    </p>
                    <p class="mt-3 max-w-xl text-sm leading-relaxed text-slate-600 sm:mt-4 sm:text-base">
                        {{ $about }}
                    </p>

                    <div class="mt-6 flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-2.5 sm:gap-3 sm:mt-7">
                        @if ($waUrl)
                            <a href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer"
                               class="inline-flex min-h-[46px] items-center justify-center rounded-xl px-5 py-3 text-sm font-semibold shadow-lg transition hover:-translate-y-0.5 active:translate-y-0 {{ $palette['button'] }}">
                                Pesan / Tanya via WhatsApp
                            </a>
                        @endif
                        <div class="grid grid-cols-2 sm:flex gap-2.5">
                            <a href="#layanan"
                               class="inline-flex min-h-[44px] items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 transition hover:bg-slate-50">
                                Daftar Harga
                            </a>
                            <a href="#cabang"
                               class="inline-flex min-h-[44px] items-center justify-center rounded-xl border border-slate-200 bg-white/70 px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-white sm:border-transparent sm:bg-transparent">
                                Lokasi Cabang →
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Highlight Info Card -->
                <div class="rounded-2xl sm:rounded-3xl border border-slate-200 bg-white p-4 sm:p-6 shadow-xl shadow-slate-200/60">
                    <div class="rounded-xl sm:rounded-2xl bg-gradient-to-br p-4 sm:p-5 text-white {{ $palette['gradient'] }}">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-white/80">Jam Operasional &amp; Outlet</div>
                        <div class="mt-1 text-lg sm:text-xl font-extrabold">{{ $operatingHours }}</div>
                        @if ($mainBranch)
                            <div class="mt-2 text-xs leading-relaxed text-white/90">
                                Outlet Utama: <span class="font-semibold">{{ $mainBranch->name }}</span>
                                @if ($mainBranch->address)
                                    — {{ $mainBranch->address }}
                                @endif
                            </div>
                        @endif
                    </div>

                    <dl class="mt-4 grid grid-cols-2 gap-2.5 sm:gap-3 text-sm">
                        <div class="rounded-xl sm:rounded-2xl border border-slate-200 bg-slate-50 p-3 sm:p-3.5">
                            <dt class="text-[11px] font-medium text-slate-500">Paket Layanan</dt>
                            <dd class="mt-0.5 text-base sm:text-lg font-extrabold text-slate-900">{{ $packages->count() }} Paket</dd>
                        </div>
                        <div class="rounded-xl sm:rounded-2xl border border-slate-200 bg-slate-50 p-3 sm:p-3.5">
                            <dt class="text-[11px] font-medium text-slate-500">Pilihan Parfum</dt>
                            <dd class="mt-0.5 text-base sm:text-lg font-extrabold text-slate-900">{{ count($parfums) }} Aroma</dd>
                        </div>
                        @if ($mainBranch)
                            <div class="col-span-2 rounded-xl sm:rounded-2xl border border-slate-200 bg-slate-50 p-3 sm:p-3.5">
                                <dt class="text-[11px] font-medium text-slate-500">Antar-Jemput Kurir</dt>
                                <dd class="mt-0.5 text-xs sm:text-sm font-bold text-slate-900">
                                    Gratis ongkir minimal {{ rtrim(rtrim(number_format((float) $mainBranch->free_delivery_min_kg, 2, ',', '.'), '0'), ',') }} kg
                                    @if ((int) $mainBranch->delivery_fee_flat > 0)
                                        <span class="font-normal text-slate-600">(di bawah itu ongkir Rp {{ number_format((int) $mainBranch->delivery_fee_flat, 0, ',', '.') }})</span>
                                    @endif
                                </dd>
                            </div>
                        @endif
                    </dl>

                    <div class="mt-3.5 rounded-xl sm:rounded-2xl border border-dashed border-slate-300 bg-slate-50/70 p-3 text-xs leading-relaxed text-slate-600">
                        <span class="font-semibold text-slate-800">Nota Digital Real-Time:</span>
                        Setiap transaksi mendapat link nota digital untuk memantau status cuci, setrika, hingga nomor rak pengambilan.
                    </div>
                </div>
            </div>
        </section>

        <!-- Layanan & Daftar Harga -->
        <section id="layanan" class="scroll-mt-24 border-t border-slate-200/80 bg-white px-4 py-10 sm:px-8 sm:py-14">
            <div class="mx-auto max-w-6xl">
                <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-[0.16em] {{ $palette['text'] }}">Daftar Harga Resmi</p>
                        <h2 class="mt-1 text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">
                            Layanan &amp; Tarif {{ $tenant->name }}
                        </h2>
                    </div>
                    @if ($waUrl)
                        <a href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer"
                           class="text-xs sm:text-sm font-semibold hover:underline {{ $palette['text'] }}">
                            Tanya estimasi atau jemput cucian →
                        </a>
                    @endif
                </div>

                @if ($packagesByCategory->isEmpty())
                    <div class="mt-6 rounded-2xl border border-slate-200 bg-slate-50 p-6 sm:p-8 text-center text-sm text-slate-600">
                        Daftar paket layanan sedang diperbarui. Silakan hubungi kami via WhatsApp untuk info tarif terbaru.
                    </div>
                @else
                    @if ($packagesByCategory->count() > 1)
                        <div class="mt-5 flex items-center gap-2 overflow-x-auto pb-1" role="tablist" aria-label="Filter kategori layanan">
                            <button type="button" data-filter-cat="all"
                                    class="pkg-filter-btn shrink-0 rounded-full border px-3.5 py-1.5 text-xs font-semibold transition {{ $palette['button'] }}">
                                Semua ({{ $packages->count() }})
                            </button>
                            @foreach ($packagesByCategory as $group)
                                <button type="button" data-filter-cat="{{ $group['key'] }}"
                                        class="pkg-filter-btn shrink-0 rounded-full border border-slate-200 bg-slate-50 px-3.5 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100">
                                    {{ $group['label'] }} ({{ $group['items']->count() }})
                                </button>
                            @endforeach
                        </div>
                    @endif

                    <div class="mt-6 sm:mt-8 space-y-8 sm:space-y-10">
                        @foreach ($packagesByCategory as $group)
                            <div class="pkg-category-group" data-category="{{ $group['key'] }}">
                                <h3 class="mb-3.5 sm:mb-4 flex items-center gap-2 text-sm sm:text-base font-bold text-slate-800">
                                    <span class="inline-block size-2 rounded-full {{ $palette['avatar'] }}"></span>
                                    {{ $group['label'] }}
                                </h3>
                                <div class="grid gap-3.5 sm:gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                    @foreach ($group['items'] as $pkg)
                                        @php
                                            $pkgWaUrl = \App\Models\Tenant::formatWhatsappUrl(
                                                $tenant->phone_wa ?: $mainBranch?->phone_wa,
                                                "Halo {$tenant->name}, saya ingin pesan paket {$pkg->name} (Rp ".number_format((int) $pkg->price, 0, ',', '.')."/{$pkg->unit_type})."
                                            );
                                        @endphp
                                        <div class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-[#F7F9FC] p-4 sm:p-5 transition hover:border-slate-300 hover:shadow-md">
                                            <div>
                                                <div class="flex items-start justify-between gap-3">
                                                    <h4 class="text-sm sm:text-base font-bold text-slate-900">{{ $pkg->name }}</h4>
                                                    <span class="shrink-0 rounded-full border px-2.5 py-0.5 text-[10px] sm:text-[11px] font-semibold uppercase {{ $palette['badge'] }}">
                                                        {{ $pkg->unit_type }}
                                                    </span>
                                                </div>
                                                <div class="mt-2.5 flex items-baseline gap-1">
                                                    <span class="text-xl sm:text-2xl font-extrabold text-slate-900">
                                                        Rp {{ number_format((int) $pkg->price, 0, ',', '.') }}
                                                    </span>
                                                    <span class="text-xs font-medium text-slate-500">/ {{ $pkg->unit_type }}</span>
                                                </div>
                                                <div class="mt-3 flex flex-wrap gap-1.5 text-[11px] sm:text-xs text-slate-600">
                                                    <span class="rounded-lg bg-white px-2.5 py-1 border border-slate-200">
                                                        Estimasi ~{{ $pkg->estimated_hours }} jam
                                                    </span>
                                                    @if ((float) $pkg->min_qty > 1)
                                                        <span class="rounded-lg bg-white px-2.5 py-1 border border-slate-200">
                                                            Min. {{ rtrim(rtrim(number_format((float) $pkg->min_qty, 2, ',', '.'), '0'), ',') }} {{ $pkg->unit_type }}
                                                        </span>
                                                    @endif
                                                </div>
                                            </div>
                                            @if ($pkgWaUrl)
                                                <a href="{{ $pkgWaUrl }}" target="_blank" rel="noopener noreferrer"
                                                   class="mt-4 inline-flex min-h-[40px] w-full items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-800 transition hover:bg-slate-100 active:scale-[0.99]">
                                                    Pesan Paket Ini
                                                </a>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>

        <!-- Pilihan Parfum -->
        <section id="parfum" class="scroll-mt-24 border-t border-slate-200/80 bg-[#F7F9FC] px-4 py-10 sm:px-8 sm:py-12">
            <div class="mx-auto max-w-6xl">
                <p class="text-[11px] font-semibold uppercase tracking-[0.16em] {{ $palette['text'] }}">Aroma Khas</p>
                <h2 class="mt-1 text-xl sm:text-2xl font-extrabold tracking-tight text-slate-900">Pilihan Parfum Tersedia</h2>
                <p class="mt-1 text-xs sm:text-sm text-slate-600">Pelanggan bebas memilih aroma parfum favorit saat menaruh cucian di kasir atau via antar-jemput.</p>

                <div class="mt-5 flex flex-wrap gap-2 sm:gap-2.5">
                    @foreach ($parfums as $parfum)
                        <span class="inline-flex items-center gap-2 rounded-full border bg-white px-3.5 py-1.5 sm:px-4 sm:py-2 text-xs sm:text-sm font-semibold text-slate-800 shadow-xs {{ $palette['border'] }}">
                            <span class="size-2 rounded-full {{ $palette['avatar'] }}"></span>
                            {{ $parfum }}
                        </span>
                    @endforeach
                </div>
            </div>
        </section>

        <!-- Cabang & Lokasi -->
        <section id="cabang" class="scroll-mt-24 border-t border-slate-200/80 bg-white px-4 py-10 sm:px-8 sm:py-14">
            <div class="mx-auto max-w-6xl">
                <p class="text-[11px] font-semibold uppercase tracking-[0.16em] {{ $palette['text'] }}">Lokasi Outlet</p>
                <h2 class="mt-1 text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">Cabang {{ $tenant->name }}</h2>

                @if ($branches->isEmpty())
                    <div class="mt-6 rounded-2xl border border-slate-200 bg-slate-50 p-6 text-sm text-slate-600">
                        Informasi alamat cabang belum tersedia. Hubungi WhatsApp kami untuk lokasi outlet terdekat.
                    </div>
                @else
                    <div class="mt-6 sm:mt-8 grid gap-4 sm:gap-5 {{ $branches->count() === 1 ? 'max-w-2xl' : 'md:grid-cols-2' }}">
                        @foreach ($branches as $branch)
                            @php
                                $branchWa = \App\Models\Tenant::formatWhatsappUrl(
                                    $branch->phone_wa ?: $tenant->phone_wa,
                                    "Halo {$tenant->name} ({$branch->name}), saya ingin tanya layanan laundry."
                                );
                                $hasCoords = $branch->latitude !== null && $branch->longitude !== null;
                                $mapsUrl = $hasCoords
                                    ? "https://www.google.com/maps?q={$branch->latitude},{$branch->longitude}"
                                    : null;
                            @endphp
                            <div class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-[#F7F9FC] p-5 sm:p-6">
                                <div>
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <h3 class="text-base sm:text-lg font-bold text-slate-900">{{ $branch->name }}</h3>
                                        <div class="flex items-center gap-2">
                                            @if ($branch->is_main)
                                                <span class="rounded-full border px-2.5 py-0.5 text-[11px] font-semibold {{ $palette['badge'] }}">
                                                    Cabang Utama
                                                </span>
                                            @endif
                                            <span class="font-mono text-[11px] text-slate-500">{{ $branch->code }}</span>
                                        </div>
                                    </div>
                                    <p class="mt-2 text-xs sm:text-sm leading-relaxed text-slate-600">
                                        {{ $branch->address ?: 'Alamat outlet tersedia via WhatsApp.' }}
                                    </p>
                                    <div class="mt-3 flex flex-wrap gap-2 text-[11px] sm:text-xs text-slate-600">
                                        @if ($branch->phone_wa)
                                            <span class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 font-mono">
                                                WA: {{ $branch->phone_wa }}
                                            </span>
                                        @endif
                                        <span class="rounded-lg border border-slate-200 bg-white px-2.5 py-1">
                                            Gratis antar-jemput min. {{ rtrim(rtrim(number_format((float) $branch->free_delivery_min_kg, 2, ',', '.'), '0'), ',') }} kg
                                        </span>
                                    </div>
                                </div>

                                <div class="mt-5 grid grid-cols-1 sm:flex sm:flex-wrap gap-2.5">
                                    @if ($branchWa)
                                        <a href="{{ $branchWa }}" target="_blank" rel="noopener noreferrer"
                                           class="inline-flex min-h-[42px] items-center justify-center rounded-xl px-4 py-2 text-xs font-semibold transition {{ $palette['button'] }}">
                                            Hubungi Cabang
                                        </a>
                                    @endif
                                    @if ($mapsUrl)
                                        <a href="{{ $mapsUrl }}" target="_blank" rel="noopener noreferrer"
                                           class="inline-flex min-h-[42px] items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-800 transition hover:bg-slate-100">
                                            Buka Google Maps
                                        </a>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    </main>

    <footer class="border-t border-slate-200 bg-[#F7F9FC] px-4 py-8 text-xs text-slate-500 sm:px-8">
        <div class="mx-auto flex max-w-6xl flex-col items-start justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <div class="font-bold text-slate-800">{{ $tenant->name }}</div>
                <div class="mt-0.5">{{ $operatingHours }}</div>
            </div>
            <div class="flex flex-wrap items-center gap-4">
                @if ($igHandle)
                    <a href="https://instagram.com/{{ $igHandle }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-slate-700 hover:underline">
                        Instagram: {{ '@' . $igHandle }}
                    </a>
                @endif
                @if ($waUrl)
                    <a href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-slate-700 hover:underline">
                        WhatsApp Resmi
                    </a>
                @endif
                <a href="{{ route('landing') }}" class="text-slate-400 hover:text-slate-700">
                    Didukung oleh KapanSaja Laundry
                </a>
            </div>
        </div>
    </footer>

    <!-- Sticky Mobile CTA Bar -->
    @if ($waUrl)
        <div class="fixed inset-x-0 bottom-0 z-40 border-t border-slate-200 bg-white/95 px-4 py-2.5 backdrop-blur-md sm:hidden">
            <div class="mx-auto flex max-w-md items-center gap-2.5">
                <a href="#layanan" class="inline-flex min-h-[42px] shrink-0 items-center justify-center rounded-xl border border-slate-300 bg-slate-50 px-3.5 text-xs font-semibold text-slate-800">
                    Harga
                </a>
                <a href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer"
                   class="inline-flex min-h-[42px] flex-1 items-center justify-center rounded-xl px-4 text-xs font-bold shadow-md {{ $palette['button'] }}">
                    Pesan / Chat WhatsApp
                </a>
            </div>
        </div>
    @endif

    @if ($packagesByCategory->count() > 1)
        <script>
            document.querySelectorAll('.pkg-filter-btn').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const selected = btn.dataset.filterCat;
                    document.querySelectorAll('.pkg-filter-btn').forEach((b) => {
                        const isActive = b === btn;
                        b.className = isActive
                            ? 'pkg-filter-btn shrink-0 rounded-full border px-3.5 py-1.5 text-xs font-semibold transition {{ $palette['button'] }}'
                            : 'pkg-filter-btn shrink-0 rounded-full border border-slate-200 bg-slate-50 px-3.5 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100';
                    });
                    document.querySelectorAll('.pkg-category-group').forEach((group) => {
                        group.style.display = selected === 'all' || group.dataset.category === selected ? '' : 'none';
                    });
                });
            });
        </script>
    @endif
</body>
</html>
