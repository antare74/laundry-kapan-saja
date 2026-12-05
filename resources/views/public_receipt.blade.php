<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nota Digital {{ $order->invoice_code }} {{ $tenant?->name }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="bg-slate-100 text-slate-900 min-h-screen py-6 px-4">
    <div class="max-w-md mx-auto bg-white rounded-3xl shadow-xl border border-slate-200 overflow-hidden">
        <div class="bg-gradient-to-r from-blue-700 to-cyan-600 text-white p-6">
            <div class="flex items-center justify-between">
                <span class="text-xs uppercase tracking-wider bg-white/20 px-2.5 py-1 rounded-full font-semibold">Nota Digital Resmi</span>
                <span class="text-xs font-mono">{{ $order->invoice_code }}</span>
            </div>
            <h1 class="text-xl font-extrabold mt-3">{{ $tenant?->name }}</h1>
            <p class="text-xs text-blue-100">{{ $order->branch?->name }}, {{ $order->branch?->address }}</p>
        </div>

        <div class="p-6 space-y-5">
            @if (session('status'))
                <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold">
                    {{ session('status') }}
                </div>
            @endif

            @php
                $stages = [
                    'queued' => 'Antrian Masuk',
                    'washing' => 'Sedang Dicuci',
                    'drying' => 'Pengeringan',
                    'ironing' => 'Disetrika Rapi',
                    'packing' => 'QC & Packing',
                    'ready' => 'Siap Diambil / Diantar',
                    'completed' => 'Selesai Diterima',
                ];
                $keys = array_keys($stages);
                $currentIndex = array_search($order->process_status, $keys);
            @endphp

            <div class="bg-slate-50 rounded-2xl p-4 border border-slate-200">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-bold text-slate-500 uppercase">Status Pengerjaan Real-Time</span>
                    <span class="text-xs font-bold px-2.5 py-0.5 rounded-full {{ $order->payment_status === 'paid' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">
                        {{ $order->payment_status === 'paid' ? 'LUNAS' : 'BELUM BAYAR' }}
                    </span>
                </div>
                <div class="text-lg font-extrabold text-blue-700">
                    {{ $stages[$order->process_status] ?? strtoupper($order->process_status) }}
                </div>
                @if($order->rack_location)
                    <div class="mt-1 text-xs font-semibold text-emerald-700">📦 Lokasi Penyimpanan: {{ $order->rack_location }}</div>
                @endif
                <div class="mt-3 grid grid-cols-7 gap-1">
                    @foreach($keys as $idx => $k)
                        <div class="h-2 rounded-full {{ $currentIndex !== false && $idx <= $currentIndex ? 'bg-blue-600' : 'bg-slate-200' }}"></div>
                    @endforeach
                </div>
            </div>

            <div class="text-xs space-y-1.5 border-b border-slate-200 pb-4">
                <div class="flex justify-between"><span class="text-slate-500">Pelanggan</span><span class="font-bold">{{ $order->customer?->name }}</span></div>
                @if ($order->total_pieces)
                    <div class="flex justify-between"><span class="text-slate-500">Jumlah Potong Wajib</span><span class="font-bold">{{ $order->total_pieces }} Pcs</span></div>
                @else
                    <div class="flex justify-between"><span class="text-slate-500">Jumlah Potong</span><span class="font-bold text-amber-700">Tidak dihitung saat diterima</span></div>
                @endif
                <div class="flex justify-between"><span class="text-slate-500">Pilihan Parfum</span><span class="font-semibold">{{ $order->parfum_choice }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Estimasi Selesai</span><span class="font-semibold">{{ $order->due_at?->format('d M Y H:i') }}</span></div>
                @if($order->precheck_condition_notes)
                    <div class="mt-2 p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900">
                        <strong>Catatan Cek Kondisi Awal:</strong> {{ $order->precheck_condition_notes }}
                    </div>
                @endif
                @foreach($order->photos as $photo)
                    <a href="{{ $photo->url }}" target="_blank" rel="noopener" class="block mt-2">
                        <img src="{{ $photo->url }}" alt="Foto cucian saat diterima" loading="lazy" class="w-full max-h-64 object-cover rounded-xl border border-slate-200">
                        <span class="text-xs text-slate-500">Foto cucian saat diterima</span>
                    </a>
                @endforeach
            </div>

            <div class="space-y-2 border-b border-slate-200 pb-4">
                <div class="text-xs font-bold text-slate-500 uppercase">Rincian Layanan</div>
                @foreach($order->items as $item)
                    <div class="flex justify-between text-sm">
                        <div>
                            <div class="font-semibold">{{ $item->package_name }}</div>
                            <div class="text-xs text-slate-500">
                                {{ $item->qty }} {{ strtoupper($item->unit_type) }}
                                @if($item->length_m && $item->width_m)
                                    ({{ $item->length_m }}m x {{ $item->width_m }}m)
                                @endif
                                × Rp {{ number_format($item->unit_price, 0, ',', '.') }}
                            </div>
                            @if($item->item_notes)
                                <div class="text-[11px] text-amber-800 bg-amber-50 border border-amber-200 rounded-md px-2 py-0.5 mt-1 inline-block">
                                    Catatan: {{ $item->item_notes }}
                                </div>
                            @endif
                        </div>
                        <div class="font-bold">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</div>
                    </div>
                @endforeach
                @if($order->delivery_fee_amount > 0)
                    <div class="flex justify-between text-xs text-slate-600">
                        <span>Ongkos Antar-Jemput</span>
                        <span>Rp {{ number_format($order->delivery_fee_amount, 0, ',', '.') }}</span>
                    </div>
                @endif
                <div class="flex justify-between text-base font-black pt-2 border-t border-dashed border-slate-300">
                    <span>Total Tagihan</span>
                    <span class="text-blue-700">Rp {{ number_format($order->total_amount, 0, ',', '.') }}</span>
                </div>
            </div>

            {{-- Bayar non-tunai langsung ke rekening/QRIS pemilik toko; kasir yang menandai lunas setelah dana masuk. --}}
            @if($order->payment_status !== 'paid' && $order->process_status !== 'voided' && $order->branch?->hasStorePaymentInfo())
                <div class="bg-white rounded-3xl p-5 border-2 border-blue-200 shadow-sm space-y-4">
                    <div class="flex items-center justify-between">
                        <div class="text-sm font-bold text-slate-900">💳 Bayar Non-Tunai</div>
                        <div class="text-base font-black text-blue-700">Rp {{ number_format($order->total_amount, 0, ',', '.') }}</div>
                    </div>

                    @if($order->branch->qris_url)
                        <div class="text-center space-y-2">
                            <img src="{{ $order->branch->qris_url }}" alt="QRIS {{ $tenant?->name }}" class="mx-auto w-full max-w-[260px] rounded-xl border border-slate-200 bg-white p-2">
                            <p class="text-[11px] text-slate-500">Scan dengan aplikasi bank / e-wallet apa pun, masukkan nominal sesuai total tagihan.</p>
                            <a href="{{ $order->branch->qris_url }}" download="QRIS-{{ $order->invoice_code }}" class="inline-block text-xs font-bold text-blue-700 underline">Simpan gambar QRIS</a>
                        </div>
                    @endif

                    @if($order->branch->bank_account_number)
                        <div class="rounded-2xl bg-slate-50 border border-slate-200 p-3.5 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="text-[11px] font-semibold text-slate-500 uppercase">Transfer {{ $order->branch->bank_name }}</div>
                                <div class="font-mono text-base font-black text-slate-900 tracking-wide">{{ $order->branch->bank_account_number }}</div>
                                @if($order->branch->bank_account_holder)
                                    <div class="text-xs text-slate-600 truncate">a.n. {{ $order->branch->bank_account_holder }}</div>
                                @endif
                            </div>
                            <button type="button" onclick="navigator.clipboard.writeText('{{ preg_replace('/\D+/', '', $order->branch->bank_account_number) }}').then(() => { this.textContent = 'Tersalin ✓'; })" class="shrink-0 px-3 py-2 rounded-xl bg-blue-700 text-white text-xs font-bold">
                                Salin
                            </button>
                        </div>
                    @endif

                    <p class="text-[11px] text-slate-500 leading-relaxed">Setelah membayar, kirim bukti transfer lewat tombol WhatsApp di bawah. Status nota berubah <strong>LUNAS</strong> setelah dikonfirmasi kasir.</p>
                </div>
            @endif

            @if($order->branch?-> phone_wa)
                @php
                    $waAsk = urlencode("Halo {$tenant?->name}, saya ingin konfirmasi cucian dengan nomor nota *{$order->invoice_code}* atas nama *{$order->customer?->name}*.");
                    $cleanPhone = preg_replace('/[^0-9]/', '', $order->branch->phone_wa);
                    if (str_starts_with($cleanPhone, '0')) {
                        $cleanPhone = '62'.substr($cleanPhone, 1);
                    }
                @endphp
                <a href="https://api.whatsapp.com/send?phone={{ $cleanPhone }}&text={{ $waAsk }}" target="_blank" class="block text-center py-3 rounded-2xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-sm transition">
                    💬 Hubungi WhatsApp Outlet (Aktifkan Update)
                </a>
            @endif

            <form method="POST" action="{{ route('public.receipt.feedback', $order->public_tracking_token) }}" class="bg-slate-50 rounded-2xl p-4 border border-slate-200 space-y-3">
                @csrf
                <div class="text-xs font-bold text-slate-700">Ada Kendala / Masukan Langsung ke Owner?</div>
                <p class="text-[11px] text-slate-500">Pesan ini dikirim privat langsung ke Pemilik Laundry agar segera ditangani.</p>
                <div class="flex gap-2">
                    @foreach([5 => '😍 Puas', 4 => '🙂 Baik', 2 => '😟 Komplain'] as $val => $lbl)
                        <label class="flex-1 text-center cursor-pointer">
                            <input type="radio" name="rating" value="{{ $val }}" {{ ($order->customer_rating ?? 5) == $val ? 'checked' : '' }} class="peer sr-only">
                            <span class="block py-1.5 px-2 rounded-xl border border-slate-300 text-xs font-semibold peer-checked:bg-blue-600 peer-checked:text-white peer-checked:border-blue-600">{{ $lbl }}</span>
                        </label>
                    @endforeach
                </div>
                <textarea name="complaint_text" rows="2" placeholder="Tulis pesan / keluhan (misal kurang wangi, jadwal antar)..." class="w-full rounded-xl border border-slate-300 p-2.5 text-xs">{{ $order->customer_complaint_text }}</textarea>
                <button type="submit" class="w-full py-2 rounded-xl bg-slate-900 text-white text-xs font-bold">Kirim ke Owner</button>
            </form>

            <div class="text-[11px] text-slate-400 leading-relaxed border-t border-slate-200 pt-3">
                <strong>Syarat & Ketentuan Layanan:</strong> {{ $order->branch?->receipt_footer_terms }}
            </div>
        </div>
    </div>
</body>
</html>
