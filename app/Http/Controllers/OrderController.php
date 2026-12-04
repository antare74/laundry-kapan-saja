<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Expense;
use App\Models\Order;
use App\Models\OrderComplaint;
use App\Models\OrderProcessLog;
use App\Models\ServicePackage;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    public function createOrder(Request $request)
    {
        $user = $request->user();
        $tenant = Tenant::findOrFail($user->tenant_id);
        $this->ensureTenantWritable($tenant);

        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'new_customer_name' => ['nullable', 'string', 'max:100'],
            'new_customer_phone' => ['nullable', 'string', 'max:30'],
            'new_customer_address' => ['nullable', 'string', 'max:255'],
            'new_customer_notes' => ['nullable', 'string', 'max:255'],
            'order_type' => ['required', 'in:walkin,pickup_delivery,b2b'],
            // Wajib dihitung, kecuali kasir sengaja memilih "tidak dihitung" (dicatat NULL & tampil di nota).
            'pieces_not_counted' => ['sometimes', 'boolean'],
            'total_pieces' => ['required_unless:pieces_not_counted,true', 'nullable', 'integer', 'min:1'],
            'parfum_choice' => ['required', 'string', 'max:60'],
            'payment_status' => ['required', 'in:unpaid,paid,b2b_billed'],
            'payment_method' => ['nullable', 'string', 'max:30'],
            'discount_amount' => ['nullable', 'integer', 'min:0'],
            'precheck_condition_notes' => ['nullable', 'string', 'max:600'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.service_package_id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'numeric', 'min:0.1'],
            'items.*.length_m' => ['nullable', 'numeric', 'min:0.1'],
            'items.*.width_m' => ['nullable', 'numeric', 'min:0.1'],
            'items.*.item_notes' => ['nullable', 'string', 'max:255'],
            // Foto bukti cucian masuk, sudah dikompres di browser (data URL base64, ±50 KB).
            'checkin_photo' => ['nullable', 'string', 'max:700000'],
        ]);

        $branch = Branch::where('id', $validated['branch_id'])->firstOrFail();
        $checkinPhoto = $this->decodeCheckinPhoto($validated['checkin_photo'] ?? null);

        $order = DB::transaction(function () use ($validated, $user, $tenant, $branch, $checkinPhoto) {
            if (! empty($validated['customer_id'])) {
                $customer = Customer::findOrFail($validated['customer_id']);
            } else {
                abort_if(empty($validated['new_customer_name']) || empty($validated['new_customer_phone']), 422, 'Pilih pelanggan atau isi Nama & No. WA pelanggan baru.');
                $customer = Customer::create([
                    'tenant_id' => $tenant->id,
                    'branch_id' => $branch->id,
                    'name' => $validated['new_customer_name'],
                    'phone_wa' => $validated['new_customer_phone'],
                    'address' => $validated['new_customer_address'] ?? null,
                    'permanent_notes' => $validated['new_customer_notes'] ?? null,
                    'is_b2b' => $validated['order_type'] === 'b2b',
                ]);
            }

            ['items' => $preparedItems, 'subtotal' => $subtotal, 'total_weight_kg' => $totalWeightKg, 'max_hours' => $maxHours, 'delivery_fee' => $deliveryFee]
                = $this->priceOrderItems($validated['items'], $branch, $validated['order_type']);

            $discount = (int) ($validated['discount_amount'] ?? 0);
            if ($discount > 0 && ! $user->isOwner()) {
                AuditLog::create([
                    'tenant_id' => $tenant->id,
                    'branch_id' => $branch->id,
                    'actor_user_id' => $user->id,
                    'actor_name' => $user->name,
                    'action' => 'DISCOUNT_APPLIED',
                    'severity' => 'warning',
                    'target_ref' => $customer->name,
                    'description' => 'Kasir memberikan potongan manual Rp '.number_format($discount, 0, ',', '.'),
                ]);
            }

            $grandTotal = max(0, $subtotal + $deliveryFee - $discount);

            $invoiceCode = 'INV-'.strtoupper(substr($branch->code, 0, 3)).'-'.now()->format('ymd').'-'.strtoupper(Str::random(3));

            $order = Order::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'created_by_user_id' => $user->id,
                'invoice_code' => $invoiceCode,
                'public_tracking_token' => Str::random(32),
                'order_type' => $validated['order_type'],
                'total_pieces' => ($validated['pieces_not_counted'] ?? false) ? null : $validated['total_pieces'],
                'total_weight_kg' => $totalWeightKg,
                'parfum_choice' => $validated['parfum_choice'],
                'process_status' => 'queued',
                'payment_status' => $validated['payment_status'],
                'payment_method' => $validated['payment_status'] === 'paid' ? ($validated['payment_method'] ?: 'cash') : null,
                'subtotal_amount' => $subtotal,
                'delivery_fee_amount' => $deliveryFee,
                'discount_amount' => $discount,
                'total_amount' => $grandTotal,
                'paid_at' => $validated['payment_status'] === 'paid' ? now() : null,
                'due_at' => now()->addHours($maxHours),
                'precheck_condition_notes' => $validated['precheck_condition_notes'] ?? null,
                'b2b_batch_code' => $validated['order_type'] === 'b2b' ? ('B2B-'.now()->format('Ym')) : null,
            ]);

            // Potong deposit setelah nota ada agar riwayat deposit bisa menunjuk ke nota; abort tetap me-rollback nota.
            if ($validated['payment_status'] === 'paid' && ($validated['payment_method'] ?? '') === 'deposit_rp') {
                $customer->adjustDeposit(-$grandTotal, 'payment', [
                    'branch_id' => $branch->id,
                    'order_id' => $order->id,
                    'notes' => "Bayar nota {$invoiceCode}",
                ]);
            }

            foreach ($preparedItems as $item) {
                $order->items()->create($item);
            }

            if ($checkinPhoto) {
                $disk = config('filesystems.default') === 's3' ? 's3' : 'public';
                $path = "temp-operational/tenant-{$tenant->id}/".now()->format('Y-m')."/{$invoiceCode}-checkin.{$checkinPhoto['extension']}";
                Storage::disk($disk)->put($path, $checkinPhoto['bytes']);

                $order->photos()->create([
                    'tenant_id' => $tenant->id,
                    'stage' => 'checkin',
                    'storage_disk' => $disk,
                    'file_path' => $path,
                    'size_kb' => max(1, (int) round(strlen($checkinPhoto['bytes']) / 1024)),
                    'expires_at' => now()->addDays(45),
                ]);
            }

            $customer->increment('total_orders_count');

            // Kurangi estimasi stok deterjen cabang secara otomatis (kontrol kebocoran bahan baku)
            if ($totalWeightKg > 0) {
                $usedMl = (int) round($totalWeightKg * $branch->detergent_ml_per_kg);
                $branch->update([
                    'detergent_stock_ml' => max(0, $branch->detergent_stock_ml - $usedMl),
                ]);
            }

            // Jika lunas tunai, tambahkan otomatis ke laci shift kasir yang sedang buka
            if ($order->payment_status === 'paid' && $order->payment_method === 'cash') {
                CashierShift::where('branch_id', $branch->id)
                    ->where('status', 'open')
                    ->latest()
                    ->first()
                    ?->increment('system_expected_cash', $grandTotal);
            }

            // Jika order antar-jemput, otomatis buat tugas kurir
            if ($validated['order_type'] === 'pickup_delivery') {
                Delivery::create([
                    'tenant_id' => $tenant->id,
                    'branch_id' => $branch->id,
                    'order_id' => $order->id,
                    'direction' => 'dropoff',
                    'customer_name' => $customer->name,
                    'customer_phone' => $customer->phone_wa,
                    'address' => $customer->address ?: 'Sesuai alamat pelanggan',
                    'delivery_fee' => $deliveryFee,
                    'cod_amount_to_collect' => $order->payment_status === 'unpaid' ? $grandTotal : 0,
                    'status' => 'pending',
                ]);
            }

            return $order->load(['items', 'customer', 'branch', 'photos']);
        });

        $data = $order->toArray();
        $data['tracking_url'] = url('/nota/'.$order->public_tracking_token);

        return response()->json([
            'message' => 'Transaksi berhasil disimpan!',
            'order' => $data,
        ], 201);
    }

    /**
     * Koreksi nota yang salah input (berat, paket, jumlah potong, catatan, diskon) selama belum lunas.
     * Nota lunas tetap harus dibatalkan dengan PIN owner, supaya uang yang sudah masuk tidak bisa diutak-atik.
     */
    public function updateOrder(Request $request, Order $order)
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['owner', 'admin_branch', 'cashier'], true), 403, 'Hanya Owner, Admin Cabang, atau Kasir yang dapat mengubah nota.');
        $this->ensureTenantWritable(Tenant::findOrFail($user->tenant_id));

        $validated = $request->validate([
            'pieces_not_counted' => ['sometimes', 'boolean'],
            'total_pieces' => ['required_unless:pieces_not_counted,true', 'nullable', 'integer', 'min:1'],
            'parfum_choice' => ['required', 'string', 'max:60'],
            'discount_amount' => ['nullable', 'integer', 'min:0'],
            'precheck_condition_notes' => ['nullable', 'string', 'max:600'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.service_package_id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'numeric', 'min:0.1'],
            'items.*.length_m' => ['nullable', 'numeric', 'min:0.1'],
            'items.*.width_m' => ['nullable', 'numeric', 'min:0.1'],
            'items.*.item_notes' => ['nullable', 'string', 'max:255'],
        ]);

        $order = DB::transaction(function () use ($order, $validated, $user) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            abort_if(in_array($order->process_status, ['voided', 'completed'], true), 422, 'Nota yang sudah diserahkan atau dibatalkan tidak bisa diubah.');
            abort_if($order->payment_status === 'paid', 422, 'Nota sudah lunas. Batalkan nota (PIN owner) lalu buat ulang bila memang salah input.');

            $branch = Branch::findOrFail($order->branch_id);
            ['items' => $items, 'subtotal' => $subtotal, 'total_weight_kg' => $totalWeightKg, 'max_hours' => $maxHours, 'delivery_fee' => $deliveryFee]
                = $this->priceOrderItems($validated['items'], $branch, $order->order_type);
            $discount = (int) ($validated['discount_amount'] ?? 0);
            $before = ['total' => (int) $order->total_amount, 'kg' => (float) $order->total_weight_kg, 'pieces' => $order->total_pieces, 'discount' => (int) $order->discount_amount];

            // ponytail: komisi tahap yang sudah tercatat tidak dihitung ulang; koreksi manual di slip gaji bila perlu.
            $order->items()->delete();
            foreach ($items as $item) {
                $order->items()->create($item);
            }

            $order->update([
                'total_pieces' => ($validated['pieces_not_counted'] ?? false) ? null : $validated['total_pieces'],
                'total_weight_kg' => $totalWeightKg,
                'parfum_choice' => $validated['parfum_choice'],
                'precheck_condition_notes' => $validated['precheck_condition_notes'] ?? null,
                'subtotal_amount' => $subtotal,
                'delivery_fee_amount' => $deliveryFee,
                'discount_amount' => $discount,
                'total_amount' => max(0, $subtotal + $deliveryFee - $discount),
                'due_at' => $order->created_at->copy()->addHours($maxHours),
            ]);

            $weightDeltaKg = $totalWeightKg - $before['kg'];
            if ($weightDeltaKg != 0) {
                $branch->update([
                    'detergent_stock_ml' => max(0, $branch->detergent_stock_ml - (int) round($weightDeltaKg * $branch->detergent_ml_per_kg)),
                ]);
            }

            Delivery::where('order_id', $order->id)->where('direction', 'dropoff')->whereNull('completed_at')->update([
                'delivery_fee' => $deliveryFee,
                'cod_amount_to_collect' => $order->payment_status === 'unpaid' ? $order->total_amount : 0,
            ]);

            AuditLog::create([
                'tenant_id' => $user->tenant_id,
                'branch_id' => $order->branch_id,
                'actor_user_id' => $user->id,
                'actor_name' => $user->name,
                'action' => 'ORDER_EDITED',
                'severity' => 'warning',
                'target_ref' => $order->invoice_code,
                'description' => "Nota {$order->invoice_code} dikoreksi: total Rp ".number_format($before['total'], 0, ',', '.')
                    .' → Rp '.number_format($order->total_amount, 0, ',', '.')
                    .", berat {$before['kg']} → {$totalWeightKg} kg"
                    .', potong '.($before['pieces'] ?? 'tidak dihitung').' → '.($order->total_pieces ?? 'tidak dihitung')
                    .', diskon Rp '.number_format($before['discount'], 0, ',', '.').' → Rp '.number_format($discount, 0, ',', '.').'.',
            ]);

            return $order->load(['items', 'customer', 'branch', 'photos']);
        });

        $data = $order->toArray();
        $data['tracking_url'] = url('/nota/'.$order->public_tracking_token);

        return response()->json(['message' => 'Nota berhasil dikoreksi. Cetak ulang nota untuk pelanggan.', 'order' => $data]);
    }

    /**
     * Harga nota dihitung ulang di server dari tarif paket (dipakai saat buat & edit nota).
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{items: array<int, array<string, mixed>>, subtotal: int, total_weight_kg: float, max_hours: int, delivery_fee: int}
     */
    private function priceOrderItems(array $rows, Branch $branch, string $orderType): array
    {
        $subtotal = 0;
        $totalWeightKg = 0;
        $maxHours = 24;
        $preparedItems = [];

        foreach ($rows as $row) {
            $pkg = ServicePackage::findOrFail($row['service_package_id']);
            $rawQty = (float) $row['qty'];
            $length = isset($row['length_m']) ? (float) $row['length_m'] : null;
            $width = isset($row['width_m']) ? (float) $row['width_m'] : null;

            if ($pkg->unit_type === 'm2' && $length && $width) {
                $rawQty = round($length * $width, 2);
            }

            $minQty = max(0.1, (float) ($pkg->min_qty ?: 1));
            $billableQty = $pkg->unit_type === 'm2' ? $rawQty : max($rawQty, $minQty);

            if ($pkg->unit_type === 'kg') {
                $totalWeightKg += $billableQty;
            }

            $noteParts = [];
            if (! empty($row['item_notes'])) {
                $noteParts[] = trim((string) $row['item_notes']);
            }
            if ($pkg->unit_type !== 'm2' && $rawQty < $minQty) {
                $noteParts[] = "Aktual {$rawQty} {$pkg->unit_type}, ditagih min. {$minQty} {$pkg->unit_type}";
            }

            $maxHours = max($maxHours, $pkg->estimated_hours);
            $lineSubtotal = (int) round($billableQty * $pkg->price);
            $subtotal += $lineSubtotal;

            $preparedItems[] = [
                'service_package_id' => $pkg->id,
                'package_name' => $pkg->name,
                'unit_type' => $pkg->unit_type,
                'qty' => $billableQty,
                'length_m' => $length,
                'width_m' => $width,
                'unit_price' => $pkg->price,
                'subtotal' => $lineSubtotal,
                'item_notes' => $noteParts ? implode(', ', $noteParts) : null,
            ];
        }

        $deliveryFee = 0;
        if ($orderType === 'pickup_delivery') {
            $deliveryFee = ($totalWeightKg >= $branch->free_delivery_min_kg && $totalWeightKg > 0)
                ? 0
                : (int) $branch->delivery_fee_flat;
        }

        return [
            'items' => $preparedItems,
            'subtotal' => $subtotal,
            'total_weight_kg' => $totalWeightKg,
            'max_hours' => $maxHours,
            'delivery_fee' => $deliveryFee,
        ];
    }

    /**
     * Isi data URL dari browser tidak dipercaya: hanya gambar webp/jpeg/png asli yang diterima.
     *
     * @return array{bytes: string, extension: string}|null
     */
    private function decodeCheckinPhoto(?string $dataUrl): ?array
    {
        if (! $dataUrl) {
            return null;
        }

        $bytes = base64_decode((string) Str::after($dataUrl, ','), true);
        $extension = $bytes === false ? null : match ((new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes)) {
            'image/webp' => 'webp',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => null,
        };

        abort_unless($extension, 422, 'Foto cucian tidak valid. Ambil ulang fotonya.');

        return ['bytes' => $bytes, 'extension' => $extension];
    }

    public function advanceOrderStage(Request $request, Order $order)
    {
        $user = $request->user();
        $validated = $request->validate([
            'next_status' => ['required', 'in:washing,drying,ironing,packing,ready,completed'],
            'rack_location' => ['nullable', 'string', 'max:30'],
            'handler_user_id' => ['nullable', 'integer'],
        ]);

        $handler = ! empty($validated['handler_user_id'])
            ? User::where('tenant_id', $user->tenant_id)->findOrFail($validated['handler_user_id'])
            : $user;

        DB::transaction(function () use ($order, $validated, $handler) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            abort_if(in_array($order->process_status, ['voided', 'completed'], true), 422, 'Nota ini sudah selesai atau dibatalkan, statusnya tidak bisa diubah lagi.');
            // Serah terima ke pelanggan hanya boleh setelah lunas, supaya papan proses tidak jadi jalan pintas melewati kasir.
            abort_if(
                $validated['next_status'] === 'completed' && ($order->process_status !== 'ready' || $order->payment_status === 'unpaid'),
                422,
                'Nota belum lunas atau belum Siap Ambil. Serahkan cucian lewat jendela Ambil & Bayar.'
            );
            $order->load('items');
            $prevStatus = $order->process_status;
            $nextStatus = $validated['next_status'];

            // Hitung komisi otomatis berdasarkan tahap yang baru diselesaikan (terkunci sesuai berat nota kasir!)
            $stageJustFinished = null;
            if ($nextStatus === 'drying' || ($prevStatus === 'queued' && $nextStatus === 'ironing')) {
                $stageJustFinished = 'washing';
            } elseif ($nextStatus === 'packing' || ($prevStatus === 'ironing' && $nextStatus === 'ready')) {
                $stageJustFinished = 'ironing';
            } elseif ($nextStatus === 'ready' && $prevStatus === 'packing') {
                $stageJustFinished = 'packing';
            }

            if ($stageJustFinished && OrderProcessLog::where('order_id', $order->id)->where('stage', $stageJustFinished)->doesntExist()) {
                $commissionTotal = 0;
                $totalUnits = 0;

                foreach ($order->items as $item) {
                    $pkg = $item->service_package_id ? ServicePackage::find($item->service_package_id) : null;
                    $totalUnits += (float) $item->qty;
                    if ($pkg) {
                        $rate = match ($stageJustFinished) {
                            'washing' => $pkg->commission_wash_per_unit,
                            'ironing' => $pkg->commission_iron_per_unit,
                            'packing' => $pkg->commission_pack_per_unit,
                            default => 0,
                        };
                        $commissionTotal += (int) round($item->qty * $rate);
                    }
                }

                OrderProcessLog::create([
                    'tenant_id' => $order->tenant_id,
                    'branch_id' => $order->branch_id,
                    'order_id' => $order->id,
                    'stage' => $stageJustFinished,
                    'handled_by_user_id' => $handler->id,
                    'handled_by_name' => $handler->name,
                    'qty_processed' => $totalUnits,
                    'commission_earned_rp' => $commissionTotal,
                    'completed_at' => now(),
                ]);
            }

            $updates = ['process_status' => $nextStatus];
            if (! empty($validated['rack_location'])) {
                $updates['rack_location'] = $validated['rack_location'];
            }
            if ($nextStatus === 'completed') {
                $updates['picked_up_at'] = now();
            }

            $order->update($updates);
        });

        return response()->json([
            'message' => 'Status cucian diperbarui & komisi tercatat otomatis!',
        ]);
    }

    public function payOrder(Request $request, Order $order)
    {
        $validated = $request->validate([
            'payment_method' => ['required', 'in:cash,qris_toko,transfer,deposit_rp'],
            'mark_picked_up' => ['nullable', 'boolean'],
        ]);

        $markPickedUp = ! empty($validated['mark_picked_up']);
        abort_if($order->process_status === 'voided', 422, 'Nota ini sudah dibatalkan.');
        abort_if(
            $markPickedUp && $order->process_status !== 'ready',
            422,
            'Cucian belum selesai diproses. Serahkan ke pelanggan setelah statusnya Siap Ambil.'
        );

        DB::transaction(function () use ($order, $validated, $markPickedUp) {
            $order = Order::lockForUpdate()->findOrFail($order->id);

            // Nota B2B ditagih rekap bulanan: saat diserahkan tidak ikut dilunasi per nota.
            $shouldCollectPayment = $order->payment_status === 'unpaid'
                || ($order->payment_status === 'b2b_billed' && ! $markPickedUp);

            if ($shouldCollectPayment) {
                if ($validated['payment_method'] === 'deposit_rp') {
                    Customer::findOrFail($order->customer_id)->adjustDeposit(-$order->total_amount, 'payment', [
                        'branch_id' => $order->branch_id,
                        'order_id' => $order->id,
                        'notes' => "Bayar nota {$order->invoice_code}",
                    ]);
                }

                $order->update([
                    'payment_status' => 'paid',
                    'payment_method' => $validated['payment_method'],
                    'paid_at' => now(),
                ]);

                if ($validated['payment_method'] === 'cash') {
                    CashierShift::where('branch_id', $order->branch_id)
                        ->where('status', 'open')
                        ->latest()
                        ->first()
                        ?->increment('system_expected_cash', $order->total_amount);
                }
            }

            if ($markPickedUp) {
                $order->update([
                    'process_status' => 'completed',
                    'picked_up_at' => now(),
                ]);
            }
        });

        return response()->json(['message' => $markPickedUp ? 'Cucian berhasil diserahkan ke pelanggan!' : 'Pembayaran nota berhasil dicatat!']);
    }

    /**
     * Anti-Fraud: Kasir DILARANG membatalkan nota tanpa PIN rahasia Owner!
     */
    public function voidOrder(Request $request, Order $order)
    {
        $user = $request->user();
        $tenant = Tenant::findOrFail($user->tenant_id);

        $validated = $request->validate([
            'owner_pin' => ['required', 'string'],
            'reason' => ['required', 'string', 'min:4', 'max:200'],
        ]);

        // Kunci per tenant (bukan per user) agar brute-force PIN tidak bisa diakali dengan ganti akun staf.
        $pinThrottleKey = 'owner-pin:'.$tenant->id;
        // Hitung dulu secara atomik sebelum Hash::check, agar request paralel tidak lolos sebelum counter naik.
        if (RateLimiter::hit($pinThrottleKey, 900) > 5) {
            abort(429, 'Terlalu banyak percobaan PIN salah. Coba lagi dalam '.(int) ceil(RateLimiter::availableIn($pinThrottleKey) / 60).' menit.');
        }

        if (! Hash::check($validated['owner_pin'], $tenant->owner_pin_hash)) {
            AuditLog::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $order->branch_id,
                'actor_user_id' => $user->id,
                'actor_name' => $user->name,
                'action' => 'PIN_VOID_FAILED',
                'severity' => 'critical',
                'target_ref' => $order->invoice_code,
                'description' => "Percobaan gagal membatalkan nota {$order->invoice_code} (PIN Owner salah!). Alasan diketik: {$validated['reason']}",
            ]);

            return response()->json([
                'message' => 'PIN Owner salah! Percobaan pembatalan ini telah dicatat ke Log Keamanan Owner.',
            ], 403);
        }

        RateLimiter::clear($pinThrottleKey);

        DB::transaction(function () use ($order, $validated, $user, $tenant) {
            // Kunci & cek ulang agar void ganda tidak mengoreksi kas / mengembalikan deposit dua kali.
            $order = Order::lockForUpdate()->findOrFail($order->id);
            abort_if($order->process_status === 'voided', 422, 'Nota ini sudah dibatalkan.');

            if ($order->payment_status === 'paid' && $order->payment_method === 'deposit_rp') {
                Customer::findOrFail($order->customer_id)->adjustDeposit((int) $order->total_amount, 'refund', [
                    'branch_id' => $order->branch_id,
                    'order_id' => $order->id,
                    'notes' => "Pengembalian dari nota batal {$order->invoice_code}",
                ]);
            }

            if ($order->payment_status === 'paid' && $order->payment_method === 'cash') {
                CashierShift::where('branch_id', $order->branch_id)
                    ->where('status', 'open')
                    ->latest()
                    ->first()
                    ?->decrement('system_expected_cash', $order->total_amount);
            }

            $order->update([
                'process_status' => 'voided',
                'void_reason' => $validated['reason'],
            ]);

            AuditLog::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $order->branch_id,
                'actor_user_id' => $user->id,
                'actor_name' => $user->name,
                'action' => 'ORDER_VOIDED',
                'severity' => 'warning',
                'target_ref' => $order->invoice_code,
                'description' => "Nota {$order->invoice_code} (Rp ".number_format($order->total_amount, 0, ',', '.').") dibatalkan dengan PIN Owner. Alasan: {$validated['reason']}",
            ]);
        });

        return response()->json(['message' => 'Nota berhasil dibatalkan dengan otorisasi PIN Owner.']);
    }

    public function storeComplaint(Request $request, Order $order)
    {
        $user = $request->user();
        $validated = $request->validate([
            'type' => ['required', 'in:missing_item,damaged,wrong_item,late,other'],
            'missing_item_desc' => ['nullable', 'string', 'max:255'],
            'missing_qty' => ['nullable', 'integer', 'min:1', 'max:100'],
            'description' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $complaint = DB::transaction(function () use ($order, $user, $validated) {
            $complaint = OrderComplaint::create([
                'tenant_id' => $user->tenant_id,
                'branch_id' => $order->branch_id,
                'order_id' => $order->id,
                'reported_by_user_id' => $user->id,
                'reported_by_name' => $user->name,
                'type' => $validated['type'],
                'missing_item_desc' => $validated['missing_item_desc'] ?? null,
                'missing_qty' => (int) ($validated['missing_qty'] ?? 1),
                'description' => $validated['description'],
                'status' => 'open',
            ]);

            $summary = trim((! empty($validated['missing_item_desc']) ? $validated['missing_item_desc'].'. ' : '').$validated['description']);
            $order->update(['customer_complaint_text' => $summary]);

            AuditLog::create([
                'tenant_id' => $user->tenant_id,
                'branch_id' => $order->branch_id,
                'actor_user_id' => $user->id,
                'actor_name' => $user->name,
                'action' => 'ORDER_COMPLAINT_OPENED',
                'severity' => 'critical',
                'target_ref' => $order->invoice_code,
                'description' => "Komplain [{$validated['type']}] pada nota {$order->invoice_code}: {$summary}",
            ]);

            return $complaint;
        });

        return response()->json([
            'message' => 'Laporan komplain / barang hilang berhasil dicatat dan dikirim ke Owner!',
            'complaint' => $complaint->load('order.customer'),
        ], 201);
    }

    public function resolveComplaint(Request $request, OrderComplaint $complaint)
    {
        $user = $request->user();
        $validated = $request->validate([
            'status' => ['required', 'in:investigating,found,compensated,closed'],
            'resolution_notes' => ['nullable', 'string', 'max:500'],
            'compensation_amount' => ['nullable', 'integer', 'min:0'],
            'record_as_expense' => ['nullable', 'boolean'],
            'paid_from_drawer' => ['nullable', 'boolean'],
        ]);

        $compAmount = (int) ($validated['compensation_amount'] ?? 0);

        DB::transaction(function () use ($complaint, $user, $validated, $compAmount) {
            $order = $complaint->order()->firstOrFail();
            $isResolved = in_array($validated['status'], ['found', 'compensated', 'closed'], true);

            $complaint->update([
                'status' => $validated['status'],
                'resolution_notes' => $validated['resolution_notes'] ?? $complaint->resolution_notes,
                'compensation_amount' => $compAmount > 0 ? $compAmount : $complaint->compensation_amount,
                'resolved_at' => $isResolved ? now() : null,
            ]);

            if (! empty($validated['record_as_expense']) && $compAmount > 0) {
                $descPart = $complaint->missing_item_desc ? " ({$complaint->missing_item_desc})" : '';
                $drawerShift = ! empty($validated['paid_from_drawer'])
                    ? CashierShift::where('branch_id', $complaint->branch_id)->where('status', 'open')->latest()->first()
                    : null;
                $drawerShift?->decrement('system_expected_cash', $compAmount);

                Expense::create([
                    'tenant_id' => $user->tenant_id,
                    'branch_id' => $complaint->branch_id,
                    'created_by_user_id' => $user->id,
                    'category' => 'ganti_rugi_klaim',
                    'title' => "Ganti Rugi Komplain {$order->invoice_code}{$descPart}",
                    'amount' => $compAmount,
                    'drawer_shift_id' => $drawerShift?->id,
                    'detergent_added_ml' => 0,
                    'expense_date' => now()->toDateString(),
                ]);
            }

            AuditLog::create([
                'tenant_id' => $user->tenant_id,
                'branch_id' => $complaint->branch_id,
                'actor_user_id' => $user->id,
                'actor_name' => $user->name,
                'action' => 'ORDER_COMPLAINT_UPDATED',
                'severity' => 'warning',
                'target_ref' => $order->invoice_code,
                'description' => "Komplain nota {$order->invoice_code} diperbarui menjadi [{$validated['status']}]"
                    .($compAmount > 0 ? ' (Ganti rugi Rp '.number_format($compAmount, 0, ',', '.').')' : '')
                    .(! empty($validated['resolution_notes']) ? ". {$validated['resolution_notes']}" : ''),
            ]);
        });

        return response()->json([
            'message' => 'Status komplain pelanggan berhasil diperbarui!',
            'complaint' => $complaint->fresh('order.customer'),
        ]);
    }
}
