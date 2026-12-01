<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\DepositTransaction;
use App\Models\EmployeeLoan;
use App\Models\Expense;
use App\Models\Guide;
use App\Models\Order;
use App\Models\OrderComplaint;
use App\Models\OrderItem;
use App\Models\OrderProcessLog;
use App\Models\Payroll;
use App\Models\ServicePackage;
use App\Models\StaffSchedule;
use App\Models\SubscriptionInvoice;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WorkspaceApiController extends Controller
{
    public function bootstrap(Request $request)
    {
        $user = $request->user();
        $guides = Guide::where('is_published', true)->orderBy('sort_order')->get();
        $announcements = Announcement::where('is_active', true)->latest()->limit(5)->get();

        if ($user->isSuperuser()) {
            $rawTenants = Tenant::withCount(['branches', 'users'])->latest()->get();
            $tenantNameMap = $rawTenants->pluck('name', 'id');

            $tenants = $rawTenants->map(function (Tenant $t) {
                $daysRemaining = $t->subscription_ends_at
                    ? max(0, (int) now()->diffInDays($t->subscription_ends_at, false))
                    : 0;

                $arr = $t->toArray();
                $arr['days_remaining'] = $daysRemaining;
                $arr['orders_count'] = Order::where('tenant_id', $t->id)->where('process_status', '!=', 'voided')->count();
                $arr['paid_revenue'] = (int) Order::where('tenant_id', $t->id)
                    ->where('payment_status', 'paid')
                    ->where('process_status', '!=', 'voided')
                    ->sum('total_amount');
                $arr['open_complaints_count'] = OrderComplaint::where('tenant_id', $t->id)
                    ->whereIn('status', ['open', 'investigating'])
                    ->count();
                $arr['overdue_orders_count'] = Order::where('tenant_id', $t->id)
                    ->whereNotIn('process_status', ['ready', 'completed', 'voided'])
                    ->whereNotNull('due_at')
                    ->where('due_at', '<', now())
                    ->count();

                return $arr;
            })->values();

            $invoices = SubscriptionInvoice::withoutGlobalScopes()->with('tenant')->latest()->limit(50)->get();
            $paidMrr = $rawTenants->where('status', 'active')->sum(function (Tenant $t) {
                if ($t->trial_ends_at && $t->trial_ends_at->isFuture() && $t->invoices()->where('status', 'paid')->count() === 0) {
                    return 0;
                }

                return $t->plan === 'juragan_500k' ? 500000 : 100000;
            });

            $expiringTenants = $tenants->filter(fn (array $t) => ($t['days_remaining'] ?? 0) <= 7 || ($t['status'] ?? 'active') !== 'active')->values();

            $openComplaintsGlobal = OrderComplaint::with('order')
                ->whereIn('status', ['open', 'investigating'])
                ->latest()
                ->limit(25)
                ->get()
                ->map(function (OrderComplaint $c) use ($tenantNameMap) {
                    $arr = $c->toArray();
                    $arr['tenant_name'] = $tenantNameMap->get($c->tenant_id) ?? 'Mitra';

                    return $arr;
                });

            $globalAuditLogs = AuditLog::latest()
                ->limit(30)
                ->get()
                ->map(function (AuditLog $log) use ($tenantNameMap) {
                    $arr = $log->toArray();
                    $arr['tenant_name'] = $tenantNameMap->get($log->tenant_id) ?? 'Platform';

                    return $arr;
                });

            return response()->json([
                'user' => $user,
                'tenant' => null,
                'impersonation' => null,
                'guides' => $guides,
                'announcements' => $announcements,
                'superuser_data' => [
                    'tenants' => $tenants,
                    'invoices' => $invoices,
                    'all_announcements' => Announcement::latest()->get(),
                    'all_guides' => Guide::orderBy('sort_order')->orderBy('id')->get(),
                    'monitoring' => [
                        'expiring_tenants' => $expiringTenants,
                        'open_complaints' => $openComplaintsGlobal,
                        'critical_audit_logs' => $globalAuditLogs,
                        'pending_invoices_count' => SubscriptionInvoice::where('status', 'pending')->count(),
                    ],
                    'stats' => [
                        'total_tenants' => $rawTenants->count(),
                        'active_tenants' => $rawTenants->where('status', 'active')->count(),
                        'total_branches' => $rawTenants->sum('branches_count'),
                        'estimated_mrr' => $paidMrr,
                        'paid_revenue_total' => SubscriptionInvoice::withoutGlobalScopes()->where('status', 'paid')->sum('amount'),
                    ],
                ],
            ]);
        }

        $tenant = Tenant::findOrFail($user->tenant_id);
        $branches = Branch::orderByDesc('is_main')->orderBy('id')->get();
        $activeBranchId = (int) ($request->query('branch_id') ?: $user->branch_id ?: $branches->first()?->id);

        if ($branches->isNotEmpty() && ! $branches->contains('id', $activeBranchId)) {
            $activeBranchId = $branches->first()->id;
        }

        $ordersQuery = Order::with(['items', 'customer', 'branch', 'processLogs', 'delivery', 'complaints', 'photos'])
            ->where('branch_id', $activeBranchId)
            ->latest()
            ->limit(100)
            ->get()
            ->map(function (Order $o) {
                $arr = $o->toArray();
                $arr['tracking_url'] = url('/nota/'.$o->public_tracking_token);

                return $arr;
            });

        $complaints = OrderComplaint::with(['order.customer'])
            ->where('branch_id', $activeBranchId)
            ->latest()
            ->limit(50)
            ->get();

        $overdueCount = Order::where('branch_id', $activeBranchId)
            ->whereNotIn('process_status', ['ready', 'completed', 'voided'])
            ->whereNotNull('due_at')
            ->where('due_at', '<', now())
            ->count();

        $openComplaintsCount = OrderComplaint::where('branch_id', $activeBranchId)
            ->whereIn('status', ['open', 'investigating'])
            ->count();

        $pendingLeaveRequestsCount = StaffSchedule::where('branch_id', $activeBranchId)
            ->where('approval_status', 'pending')
            ->count();

        // Shift kasir sedang aktif (sembunyikan system_expected_cash dari role kasir agar Blind Cash Count murni!)
        $openShift = CashierShift::where('branch_id', $activeBranchId)
            ->where('status', 'open')
            ->latest()
            ->first();

        if ($openShift && ! $user->isOwner()) {
            $openShift->makeHidden(['system_expected_cash']);
        }

        $closedShifts = $user->isOwner()
            ? CashierShift::where('branch_id', $activeBranchId)->where('status', 'closed')->latest()->limit(15)->get()
            : [];

        // Ringkasan Keuangan Lintas Cabang (Fitur Pengunci Paket Juragan 500rb jika >3 cabang / Owner Summary)
        $allBranchRevenue = Order::where('payment_status', 'paid')->sum('total_amount');
        $branchRevenue = Order::where('branch_id', $activeBranchId)->where('payment_status', 'paid')->sum('total_amount');
        $branchUnpaid = Order::where('branch_id', $activeBranchId)->where('payment_status', 'unpaid')->where('process_status', '!=', 'voided')->sum('total_amount');
        $branchExpenses = Expense::where('branch_id', $activeBranchId)->sum('amount');

        $impersonation = $request->session()->has('impersonator_superuser_id')
            ? [
                'active' => true,
                'superuser_name' => (string) $request->session()->get('impersonator_superuser_name', 'Superuser'),
            ]
            : null;

        return response()->json([
            'user' => $user,
            'impersonation' => $impersonation,
            'tenant' => array_merge($tenant->toArray(), [
                'days_remaining' => $tenant->subscription_ends_at ? max(0, (int) now()->diffInDays($tenant->subscription_ends_at, false)) : 0,
                'parfum_options' => $tenant->parfumOptions(),
                'is_trial' => $tenant->isOnTrial(),
                'grace_days_left' => $tenant->graceDaysLeft(),
                'orders_total' => Order::count(),
            ]),
            'active_branch_id' => $activeBranchId,
            'branches' => $branches,
            'packages' => ServicePackage::when(! $user->isOwner(), function ($query) {
                $query->where('is_active', true);
            })->orderByDesc('is_active')->orderBy('category')->orderBy('name')->get(),
            'customers' => Customer::orderBy('name')->limit(200)->get(),
            'orders' => $ordersQuery,
            'complaints' => $complaints,
            'deliveries' => Delivery::with('order:id,invoice_code,payment_status,process_status,total_amount')->where('branch_id', $activeBranchId)->latest()->limit(50)->get(),
            'staff' => User::where('tenant_id', $tenant->id)->orderByDesc('is_active')->orderBy('role')->orderBy('name')->get(),
            'attendances' => Attendance::with('user')->where('branch_id', $activeBranchId)->latest('work_date')->limit(50)->get(),
            'schedules' => StaffSchedule::with('user')->where('branch_id', $activeBranchId)->orderBy('schedule_date')->limit(60)->get(),
            'loans' => EmployeeLoan::with('user')->orderBy('is_settled')->latest()->limit(50)->get(),
            'payrolls' => Payroll::with('user')->latest()->limit(30)->get(),
            'open_shift' => $openShift,
            'closed_shifts' => $closedShifts,
            'expenses' => Expense::where('branch_id', $activeBranchId)->latest('expense_date')->limit(40)->get(),
            'audit_logs' => $user->isOwner() ? AuditLog::latest()->limit(40)->get() : [],
            'subscription_invoices' => SubscriptionInvoice::latest()->limit(20)->get(),
            'guides' => $guides,
            'announcements' => $announcements,
            'metrics' => [
                'branch_revenue' => $branchRevenue,
                'branch_unpaid' => $branchUnpaid,
                'branch_expenses' => $branchExpenses,
                'branch_net_profit' => (int) $branchRevenue - (int) $branchExpenses,
                'all_branches_revenue' => $allBranchRevenue,
                'overdue_orders_count' => $overdueCount,
                'open_complaints_count' => $openComplaintsCount,
                'pending_leave_requests_count' => $pendingLeaveRequestsCount,
            ],
        ]);
    }

    private function ensureTenantWritable(Tenant $tenant): void
    {
        if ($tenant->status === 'suspended') {
            abort(402, 'Masa aktif langganan toko Anda telah habis. Silakan perpanjang paket di jendela Langganan untuk kembali mencatat transaksi.');
        }
    }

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

    public function updateTenant(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isOwner(), 403, 'Hanya Owner yang dapat mengubah profil toko.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'owner_name' => ['required', 'string', 'max:100'],
            'phone_wa' => ['nullable', 'string', 'max:30'],
            'slug' => [
                'nullable',
                'string',
                'max:80',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('tenants', 'slug')->ignore($user->tenant_id),
            ],
            'tagline' => ['nullable', 'string', 'max:160'],
            'about_text' => ['nullable', 'string', 'max:1000'],
            'operating_hours' => ['nullable', 'string', 'max:100'],
            'instagram_handle' => ['nullable', 'string', 'max:80'],
            'accent_color' => ['nullable', 'in:blue,emerald,violet,amber,rose,slate'],
            'landing_enabled' => ['nullable', 'boolean'],
            'owner_pin' => ['nullable', 'digits_between:4,6'],
            'parfum_options' => ['nullable', 'array', 'max:20'],
            'parfum_options.*' => ['string', 'max:60'],
        ]);

        $tenant = Tenant::findOrFail($user->tenant_id);
        $updates = [
            'name' => $validated['name'],
            'owner_name' => $validated['owner_name'],
            'phone_wa' => $validated['phone_wa'] ?? $tenant->phone_wa,
        ];

        if (! empty($validated['slug'])) {
            $updates['slug'] = $validated['slug'];
        }

        foreach (['tagline', 'about_text', 'operating_hours', 'instagram_handle'] as $textField) {
            if (array_key_exists($textField, $validated)) {
                $val = trim((string) ($validated[$textField] ?? ''));
                $updates[$textField] = $val !== '' ? $val : null;
            }
        }

        if (! empty($validated['accent_color'])) {
            $updates['accent_color'] = $validated['accent_color'];
        }

        if (array_key_exists('landing_enabled', $validated)) {
            $updates['landing_enabled'] = (bool) $validated['landing_enabled'];
        }

        if (! empty($validated['owner_pin'])) {
            $updates['owner_pin_hash'] = Hash::make($validated['owner_pin']);
        }

        if (array_key_exists('parfum_options', $validated)) {
            $cleanParfums = array_values(array_unique(array_filter(array_map(
                static fn ($p) => trim((string) $p),
                $validated['parfum_options'] ?? []
            ))));
            $updates['parfum_options_json'] = $cleanParfums !== [] ? $cleanParfums : null;
        }

        $tenant->update($updates);
        $freshTenant = $tenant->fresh();

        return response()->json([
            'message' => 'Profil toko & pengaturan parfum berhasil diperbarui!',
            'tenant' => array_merge($freshTenant->toArray(), [
                'parfum_options' => $freshTenant->parfumOptions(),
            ]),
        ]);
    }

    /**
     * Aturan Multi-Cabang: Gratis 3 cabang pertama di Paket 100rb, cabang ke-4 wajib Paket Juragan 500rb!
     */
    public function storeBranch(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isOwner(), 403, 'Hanya Owner yang dapat menambah cabang.');

        $tenant = Tenant::findOrFail($user->tenant_id);
        $currentCount = Branch::where('is_active', true)->count();

        if ($currentCount >= $tenant->max_branches) {
            return response()->json([
                'requires_upgrade' => true,
                'message' => "Kuota cabang Paket Rp 100.000 gratis untuk {$tenant->max_branches} cabang pertama. Untuk menambah cabang ke-".($currentCount + 1).' dst, silakan upgrade ke Paket Juragan (Rp 500.000/bulan).',
            ], 402);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:15'],
            'address' => ['required', 'string', 'max:255'],
            'phone_wa' => ['required', 'string', 'max:30'],
            'free_delivery_min_kg' => ['nullable', 'numeric', 'min:0'],
            'delivery_fee_flat' => ['nullable', 'integer', 'min:0'],
            'detergent_ml_per_kg' => ['nullable', 'integer', 'min:1', 'max:500'],
            'receipt_footer_terms' => ['nullable', 'string', 'max:500'],
        ]);

        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'code' => strtoupper($validated['code']),
            'name' => $validated['name'],
            'address' => $validated['address'],
            'phone_wa' => $validated['phone_wa'],
            'gps_radius_meters' => 300,
            'free_delivery_min_kg' => $validated['free_delivery_min_kg'] ?? 5,
            'delivery_fee_flat' => $validated['delivery_fee_flat'] ?? 10000,
            'detergent_ml_per_kg' => (int) ($validated['detergent_ml_per_kg'] ?? 35),
            'receipt_footer_terms' => $validated['receipt_footer_terms'] ?? 'Klaim maks 1x24 jam sejak diambil disertai nota. Ganti rugi maks 10x tarif cuci item terkait.',
            'is_main' => false,
            'is_active' => true,
        ]);

        return response()->json([
            'message' => 'Cabang baru berhasil ditambahkan!',
            'branch' => $branch,
        ], 201);
    }

    public function updateBranch(Request $request, Branch $branch)
    {
        $user = $request->user();
        abort_unless($user->isOwner() && (int) $branch->tenant_id === (int) $user->tenant_id, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:15'],
            'address' => ['required', 'string', 'max:255'],
            'phone_wa' => ['required', 'string', 'max:30'],
            'free_delivery_min_kg' => ['nullable', 'numeric', 'min:0'],
            'delivery_fee_flat' => ['nullable', 'integer', 'min:0'],
            'detergent_ml_per_kg' => ['nullable', 'integer', 'min:1', 'max:500'],
            'receipt_footer_terms' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($branch->is_main && array_key_exists('is_active', $validated) && ! $validated['is_active']) {
            return response()->json(['message' => 'Cabang utama tidak dapat dinonaktifkan.'], 422);
        }

        $branch->update([
            'name' => $validated['name'],
            'code' => strtoupper($validated['code']),
            'address' => $validated['address'],
            'phone_wa' => $validated['phone_wa'],
            'free_delivery_min_kg' => $validated['free_delivery_min_kg'] ?? $branch->free_delivery_min_kg,
            'delivery_fee_flat' => $validated['delivery_fee_flat'] ?? $branch->delivery_fee_flat,
            'detergent_ml_per_kg' => (int) ($validated['detergent_ml_per_kg'] ?? $branch->detergent_ml_per_kg ?? 35),
            'receipt_footer_terms' => $validated['receipt_footer_terms'] ?? $branch->receipt_footer_terms,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $branch->is_active,
        ]);

        return response()->json([
            'message' => "Cabang {$branch->name} berhasil diperbarui!",
            'branch' => $branch->fresh(),
        ]);
    }

    public function deleteBranch(Request $request, Branch $branch)
    {
        $user = $request->user();
        abort_unless($user->isOwner() && (int) $branch->tenant_id === (int) $user->tenant_id, 403);

        if ($branch->is_main) {
            return response()->json(['message' => 'Cabang utama tidak dapat dihapus.'], 422);
        }

        $hasData = Order::where('branch_id', $branch->id)->exists()
            || Expense::where('branch_id', $branch->id)->exists()
            || User::where('branch_id', $branch->id)->exists();

        if ($hasData) {
            $branch->update(['is_active' => false]);

            return response()->json([
                'message' => "Cabang {$branch->name} sudah memiliki riwayat transaksi atau staf sehingga dinonaktifkan.",
                'archived' => true,
                'branch' => $branch->fresh(),
            ]);
        }

        $name = $branch->name;
        $branch->delete();

        return response()->json([
            'message' => "Cabang {$name} berhasil dihapus!",
            'deleted' => true,
        ]);
    }

    public function updateBranchLocation(Request $request, Branch $branch)
    {
        abort_unless($request->user()->isOwner(), 403);

        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'gps_radius_meters' => ['required', 'integer', 'min:50', 'max:2000'],
        ]);

        $branch->update($validated);

        return response()->json([
            'message' => "Titik lokasi cabang & toleransi radius {$validated['gps_radius_meters']}m berhasil disimpan!",
            'branch' => $branch,
        ]);
    }

    public function storePackage(Request $request)
    {
        abort_unless($request->user()->isOwner(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'category' => ['required', 'in:kiloan,satuan,meteran,express'],
            'unit_type' => ['required', 'in:kg,pcs,m2'],
            'price' => ['required', 'integer', 'min:500'],
            'min_qty' => ['nullable', 'numeric', 'min:0.1', 'max:100'],
            'estimated_hours' => ['required', 'integer', 'min:1'],
            'commission_wash_per_unit' => ['required', 'integer', 'min:0'],
            'commission_iron_per_unit' => ['required', 'integer', 'min:0'],
            'commission_pack_per_unit' => ['nullable', 'integer', 'min:0'],
        ]);

        $pkg = ServicePackage::create(array_merge($validated, [
            'min_qty' => (float) ($validated['min_qty'] ?? 1),
            'commission_pack_per_unit' => (int) ($validated['commission_pack_per_unit'] ?? 200),
            'is_active' => true,
        ]));

        return response()->json(['message' => 'Paket layanan tersimpan!', 'package' => $pkg], 201);
    }

    public function updatePackage(Request $request, ServicePackage $package)
    {
        abort_unless($request->user()->isOwner() && (int) $package->tenant_id === (int) $request->user()->tenant_id, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'category' => ['required', 'in:kiloan,satuan,meteran,express'],
            'unit_type' => ['required', 'in:kg,pcs,m2'],
            'price' => ['required', 'integer', 'min:500'],
            'min_qty' => ['nullable', 'numeric', 'min:0.1', 'max:100'],
            'estimated_hours' => ['required', 'integer', 'min:1'],
            'commission_wash_per_unit' => ['required', 'integer', 'min:0'],
            'commission_iron_per_unit' => ['required', 'integer', 'min:0'],
            'commission_pack_per_unit' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $package->update([
            'name' => $validated['name'],
            'category' => $validated['category'],
            'unit_type' => $validated['unit_type'],
            'price' => (int) $validated['price'],
            'min_qty' => (float) ($validated['min_qty'] ?? 1),
            'estimated_hours' => (int) $validated['estimated_hours'],
            'commission_wash_per_unit' => (int) $validated['commission_wash_per_unit'],
            'commission_iron_per_unit' => (int) $validated['commission_iron_per_unit'],
            'commission_pack_per_unit' => (int) ($validated['commission_pack_per_unit'] ?? $package->commission_pack_per_unit ?? 200),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $package->is_active,
        ]);

        return response()->json([
            'message' => "Paket {$package->name} berhasil diperbarui!",
            'package' => $package->fresh(),
        ]);
    }

    public function deletePackage(Request $request, ServicePackage $package)
    {
        abort_unless($request->user()->isOwner() && (int) $package->tenant_id === (int) $request->user()->tenant_id, 403);

        $hasHistory = OrderItem::where('service_package_id', $package->id)->exists();

        if ($hasHistory) {
            $package->update(['is_active' => false]);

            return response()->json([
                'message' => "Paket {$package->name} pernah dipakai pada riwayat nota sehingga dinonaktifkan (disembunyikan dari Kasir).",
                'archived' => true,
                'package' => $package->fresh(),
            ]);
        }

        $name = $package->name;
        $package->delete();

        return response()->json([
            'message' => "Paket {$name} berhasil dihapus!",
            'deleted' => true,
        ]);
    }

    public function storeCustomer(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:100'],
            'phone_wa' => ['required', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'permanent_notes' => ['nullable', 'string', 'max:255'],
            'is_b2b' => ['nullable', 'boolean'],
        ]);

        $customer = Customer::create([
            'branch_id' => $validated['branch_id'] ?? $request->user()->branch_id,
            'name' => $validated['name'],
            'phone_wa' => $validated['phone_wa'],
            'address' => $validated['address'] ?? null,
            'permanent_notes' => $validated['permanent_notes'] ?? null,
            'is_b2b' => (bool) ($validated['is_b2b'] ?? false),
        ]);

        return response()->json(['message' => 'Pelanggan berhasil disimpan!', 'customer' => $customer], 201);
    }

    public function updateCustomer(Request $request, Customer $customer)
    {
        abort_unless((int) $customer->tenant_id === (int) $request->user()->tenant_id, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone_wa' => ['required', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'permanent_notes' => ['nullable', 'string', 'max:255'],
            'is_b2b' => ['nullable', 'boolean'],
        ]);

        $customer->update([
            'name' => $validated['name'],
            'phone_wa' => $validated['phone_wa'],
            'address' => $validated['address'] ?? null,
            'permanent_notes' => $validated['permanent_notes'] ?? null,
            'is_b2b' => array_key_exists('is_b2b', $validated) ? (bool) $validated['is_b2b'] : $customer->is_b2b,
        ]);

        return response()->json([
            'message' => "Data pelanggan {$customer->name} berhasil diperbarui!",
            'customer' => $customer->fresh(),
        ]);
    }

    public function deleteCustomer(Request $request, Customer $customer)
    {
        abort_unless((int) $customer->tenant_id === (int) $request->user()->tenant_id, 403);
        abort_unless(in_array($request->user()->role, ['owner', 'admin_branch', 'cashier'], true), 403);

        if ($customer->orders()->exists() || (int) $customer->deposit_balance_rp > 0) {
            return response()->json([
                'message' => 'Pelanggan tidak dapat dihapus karena masih memiliki riwayat transaksi atau sisa saldo deposit. Silakan edit datanya saja.',
            ], 422);
        }

        $name = $customer->name;
        $customer->delete();

        return response()->json([
            'message' => "Pelanggan {$name} berhasil dihapus!",
        ]);
    }

    public function topupCustomerDeposit(Request $request, Customer $customer)
    {
        $validated = $request->validate([
            'amount_rp' => ['required', 'integer', 'min:10000', 'max:10000000'],
            'payment_method' => ['required', 'in:cash,qris_toko,transfer'],
            'branch_id' => ['required', 'integer'],
        ]);

        $user = $request->user();
        abort_unless(in_array($user->role, ['owner', 'admin_branch', 'cashier'], true), 403, 'Hanya Owner, Admin Cabang, atau Kasir yang dapat mengisi saldo deposit.');
        $this->ensureTenantWritable(Tenant::findOrFail($user->tenant_id));
        // Global scope tenant membuat cabang milik tenant lain ikut 404.
        $branch = Branch::findOrFail($validated['branch_id']);

        DB::transaction(function () use ($customer, $validated, $user, $branch) {
            $customer->adjustDeposit($validated['amount_rp'], 'topup', [
                'branch_id' => $branch->id,
                'payment_method' => $validated['payment_method'],
            ]);

            AuditLog::create([
                'tenant_id' => $user->tenant_id,
                'branch_id' => $branch->id,
                'actor_user_id' => $user->id,
                'actor_name' => $user->name,
                'action' => 'DEPOSIT_TOPUP',
                'severity' => 'info',
                'target_ref' => $customer->name,
                'description' => 'Isi saldo deposit Rp '.number_format($validated['amount_rp'], 0, ',', '.')." via {$validated['payment_method']} untuk {$customer->name}.",
            ]);

            if ($validated['payment_method'] === 'cash') {
                CashierShift::where('branch_id', $branch->id)
                    ->where('status', 'open')
                    ->latest()
                    ->first()
                    ?->increment('system_expected_cash', $validated['amount_rp']);
            }
        });

        return response()->json(['message' => 'Saldo deposit pelanggan berhasil ditambah!']);
    }

    /**
     * Bootstrap hanya mengirim 200 pelanggan; pencarian ini menjangkau sisanya.
     */
    public function searchCustomers(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['owner', 'admin_branch', 'cashier'], true), 403);

        $validated = $request->validate(['q' => ['required', 'string', 'min:2', 'max:60']]);
        $term = '%'.$validated['q'].'%';

        return response()->json([
            'customers' => Customer::where(function ($query) use ($term) {
                $query->where('name', 'like', $term)
                    ->orWhere('phone_wa', 'like', $term)
                    ->orWhere('address', 'like', $term);
            })->orderBy('name')->limit(30)->get(),
        ]);
    }

    public function depositHistory(Request $request, Customer $customer)
    {
        abort_unless(in_array($request->user()->role, ['owner', 'admin_branch', 'cashier'], true), 403);

        return response()->json([
            'transactions' => $customer->depositTransactions()
                ->with(['actor:id,name', 'order:id,invoice_code'])
                ->latest('id')
                ->limit(50)
                ->get(),
        ]);
    }

    public function storePickupTask(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
            'customer_name' => ['required', 'string', 'max:100'],
            'customer_phone' => ['required', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:255'],
            'courier_user_id' => ['nullable', 'integer'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $delivery = Delivery::create([
            'branch_id' => $validated['branch_id'],
            'direction' => 'pickup',
            'courier_user_id' => $validated['courier_user_id'] ?? null,
            'customer_name' => $validated['customer_name'],
            'customer_phone' => $validated['customer_phone'],
            'address' => $validated['address'],
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'status' => ! empty($validated['courier_user_id']) ? 'assigned' : 'pending',
        ]);

        return response()->json(['message' => 'Jadwal penjemputan kurir dibuat!', 'delivery' => $delivery], 201);
    }

    public function updateDelivery(Request $request, Delivery $delivery)
    {
        abort_unless((int) $delivery->tenant_id === (int) $request->user()->tenant_id, 403);

        $validated = $request->validate([
            'courier_user_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:pending,assigned,on_the_way,completed'],
            'customer_name' => ['nullable', 'string', 'max:100'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'delivery_fee' => ['nullable', 'integer', 'min:0'],
            'cod_amount_to_collect' => ['nullable', 'integer', 'min:0'],
            'proof_note' => ['nullable', 'string', 'max:200'],
            'settle_cod' => ['nullable', 'boolean'],
        ]);

        $targetStatus = $validated['status'] ?? $delivery->status;
        $isFinishingDropoff = $targetStatus === 'completed' && ! $delivery->completed_at && $delivery->direction === 'dropoff' && $delivery->order_id;
        abort_if(
            $isFinishingDropoff && ! in_array(Order::find($delivery->order_id)?->process_status, ['ready', 'completed', 'voided', null], true),
            422,
            'Cucian nota ini belum Siap Ambil, jadi belum bisa diantar ke pelanggan.'
        );
        $hasCourierKey = array_key_exists('courier_user_id', $validated);
        abort_if(
            $targetStatus === 'completed' && ! $hasCourierKey && ! $delivery->courier_user_id && $request->user()->role !== 'courier',
            422,
            'Tugaskan kurir terlebih dahulu (tombol Edit) agar komisi antar-jemput tercatat ke kurir yang benar.'
        );
        $courierId = $hasCourierKey
            ? ($validated['courier_user_id'] ? (int) $validated['courier_user_id'] : null)
            : ($delivery->courier_user_id ?? $request->user()->id);
        $courier = $courierId ? User::where('tenant_id', $request->user()->tenant_id)->find($courierId) : null;

        $updates = [
            'courier_user_id' => $courier?->id,
            'status' => $targetStatus,
            'customer_name' => $validated['customer_name'] ?? $delivery->customer_name,
            'customer_phone' => $validated['customer_phone'] ?? $delivery->customer_phone,
            'address' => $validated['address'] ?? $delivery->address,
            'latitude' => array_key_exists('latitude', $validated) ? $validated['latitude'] : $delivery->latitude,
            'longitude' => array_key_exists('longitude', $validated) ? $validated['longitude'] : $delivery->longitude,
            'delivery_fee' => $validated['delivery_fee'] ?? $delivery->delivery_fee,
            'cod_amount_to_collect' => $validated['cod_amount_to_collect'] ?? $delivery->cod_amount_to_collect,
        ];

        if ($targetStatus === 'pending' && $courier && ! isset($validated['status'])) {
            $updates['status'] = 'assigned';
        }

        if (array_key_exists('proof_note', $validated)) {
            $updates['proof_note'] = $validated['proof_note'];
        }

        if ($targetStatus === 'completed' && ! $delivery->completed_at) {
            $updates['completed_at'] = now();
            $updates['courier_commission_rp'] = $courier?->courier_commission_per_trip ?: 3000;
            $updates['cod_collected_amount'] = $delivery->cod_amount_to_collect;
        }

        if (! empty($validated['settle_cod']) && ! $delivery->cod_settled_to_cashier) {
            $updates['cod_settled_to_cashier'] = true;
            if ($delivery->cod_collected_amount > 0) {
                CashierShift::where('branch_id', $delivery->branch_id)
                    ->where('status', 'open')
                    ->latest()
                    ->first()
                    ?->increment('system_expected_cash', $delivery->cod_collected_amount);
            }
        }

        DB::transaction(function () use ($delivery, $updates, $isFinishingDropoff) {
            $delivery->update($updates);

            if ($isFinishingDropoff) {
                $this->handOverDeliveredOrder($delivery);
            }
        });

        return response()->json(['message' => 'Tugas kurir diperbarui!', 'delivery' => $delivery->fresh()]);
    }

    /**
     * Cucian yang sudah diantar kurir = sudah diserahkan. Bila COD yang ditagih menutup total nota, nota ikut lunas
     * (metode "cod"; uangnya masuk laci saat kurir setor), jadi kasir tidak menagih pelanggan dua kali.
     */
    private function handOverDeliveredOrder(Delivery $delivery): void
    {
        $order = Order::lockForUpdate()->find($delivery->order_id);
        if (! $order || $order->process_status === 'voided') {
            return;
        }

        $updates = ['process_status' => 'completed', 'picked_up_at' => $order->picked_up_at ?? now()];
        if ($order->payment_status === 'unpaid' && (int) $delivery->cod_collected_amount >= (int) $order->total_amount) {
            $updates += ['payment_status' => 'paid', 'payment_method' => 'cod', 'paid_at' => now()];
        }

        $order->update($updates);
    }

    public function deleteDelivery(Request $request, Delivery $delivery)
    {
        $user = $request->user();
        abort_unless((int) $delivery->tenant_id === (int) $user->tenant_id, 403);
        abort_unless(in_array($user->role, ['owner', 'admin_branch', 'cashier'], true), 403);

        if ($delivery->status === 'completed') {
            return response()->json([
                'message' => 'Tugas kurir yang sudah selesai tidak dapat dihapus karena tercatat pada komisi.',
            ], 422);
        }

        $delivery->delete();

        return response()->json(['message' => 'Tugas kurir berhasil dihapus!']);
    }

    public function clockAttendance(Request $request)
    {
        $user = $request->user();
        // Jarak, telat & lembur dihitung server: karyawan hanya mengirim koordinat asli perangkat.
        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
            'selfie_note' => ['nullable', 'string', 'max:120'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $branch = Branch::findOrFail($validated['branch_id']);
        $maxRadius = (int) ($branch->gps_radius_meters ?: 300);
        $hasDeviceGps = isset($validated['latitude'], $validated['longitude']);
        $hasBranchGps = $branch->latitude !== null && $branch->longitude !== null;
        $distance = $hasDeviceGps && $hasBranchGps
            ? self::distanceInMeters((float) $validated['latitude'], (float) $validated['longitude'], (float) $branch->latitude, (float) $branch->longitude)
            : 0;

        if ($user->role !== 'courier') {
            abort_unless($hasBranchGps, 422, "Titik GPS cabang {$branch->name} belum diatur. Minta Owner mengatur lewat menu Cabang & Harga, tombol Set GPS.");
            abort_unless($hasDeviceGps, 422, 'Lokasi perangkat tidak terbaca. Izinkan akses lokasi di browser, lalu coba lagi.');

            if ($distance > $maxRadius) {
                return response()->json([
                    'message' => "Absensi ditolak! Jarak Anda ({$distance}m) berada di luar batas toleransi radius {$maxRadius}m dari titik cabang {$branch->name}.",
                ], 422);
            }
        }

        $today = now()->toDateString();
        $attendance = Attendance::where('user_id', $user->id)->where('work_date', $today)->first();

        if (! $attendance) {
            $shiftStart = now()->setTimeFromTimeString($user->shift_start ?: '08:00');
            $lateMins = max(0, (int) floor($shiftStart->diffInMinutes(now(), false)));
            Attendance::create([
                'tenant_id' => $user->tenant_id,
                'branch_id' => $branch->id,
                'user_id' => $user->id,
                'work_date' => $today,
                'clock_in_at' => now(),
                'worked_hours' => 0,
                'late_minutes' => $lateMins,
                'overtime_hours' => 0,
                'gps_distance_meters' => $distance,
                'selfie_note' => ($validated['selfie_note'] ?? null) ?: "Terverifikasi GPS ({$distance}m / maks {$maxRadius}m)",
                'status' => $lateMins > 0 ? 'late' : 'present',
            ]);

            return response()->json(['message' => "Absen MASUK tercatat (Jarak {$distance}m dari titik toko, batas {$maxRadius}m)."]);
        }

        abort_if($attendance->clock_out_at !== null, 422, 'Absen pulang hari ini sudah tercatat. Hubungi Owner bila perlu koreksi.');

        $worked = $attendance->clock_in_at ? round(max(0, $attendance->clock_in_at->diffInMinutes(now()) / 60), 2) : 0.0;
        $overtime = max(0, round($worked - 8, 1));

        $attendance->update([
            'clock_out_at' => now(),
            'worked_hours' => $worked,
            'overtime_hours' => $overtime,
        ]);

        return response()->json(['message' => "Absen PULANG tercatat (Total kerja: {$worked} jam, Lembur: {$overtime} jam)."]);
    }

    /**
     * Jarak dua titik GPS (rumus haversine), dibulatkan ke meter.
     */
    private static function distanceInMeters(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $earthRadius = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return (int) round($earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a)));
    }

    public function storeSchedule(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
            'user_id' => ['required', 'integer'],
            'schedule_date' => ['required', 'date'],
            'type' => ['required', 'in:work,day_off,leave,sick,permit'],
            'shift_label' => ['required', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:200'],
        ]);

        $targetUserId = $user->isOwner() ? (int) $validated['user_id'] : $user->id;
        $staff = User::where('tenant_id', $user->tenant_id)->findOrFail($targetUserId);
        $approvalStatus = $user->isOwner() ? 'approved' : 'pending';

        $schedule = StaffSchedule::updateOrCreate(
            [
                'user_id' => $staff->id,
                'schedule_date' => $validated['schedule_date'],
            ],
            [
                'tenant_id' => $user->tenant_id,
                'branch_id' => $validated['branch_id'],
                'type' => $validated['type'],
                'shift_label' => $validated['shift_label'],
                'notes' => $validated['notes'] ?? null,
                'approval_status' => $approvalStatus,
                'requested_by_user_id' => $user->id,
            ]
        );

        return response()->json([
            'message' => $user->isOwner()
                ? 'Jadwal kalender / cuti karyawan berhasil disimpan!'
                : 'Pengajuan izin/cuti terkirim & menunggu persetujuan Owner.',
            'schedule' => $schedule->load('user'),
        ], 201);
    }

    public function approveSchedule(Request $request, StaffSchedule $schedule)
    {
        abort_unless($request->user()->isOwner(), 403, 'Hanya Owner yang dapat menyetujui jadwal/cuti.');

        $validated = $request->validate([
            'approval_status' => ['required', 'in:approved,rejected'],
            'notes' => ['nullable', 'string', 'max:200'],
        ]);

        $schedule->update([
            'approval_status' => $validated['approval_status'],
            'notes' => $validated['notes'] ?? $schedule->notes,
        ]);

        return response()->json([
            'message' => $validated['approval_status'] === 'approved'
                ? 'Pengajuan izin / cuti disetujui!'
                : 'Pengajuan izin / cuti ditolak.',
            'schedule' => $schedule->fresh('user'),
        ]);
    }

    public function deleteSchedule(Request $request, StaffSchedule $schedule)
    {
        $user = $request->user();
        abort_unless((int) $schedule->tenant_id === (int) $user->tenant_id, 403);

        $canDeleteOwnPending = (int) $schedule->user_id === (int) $user->id && $schedule->approval_status === 'pending';
        abort_unless($user->isOwner() || $canDeleteOwnPending, 403, 'Hanya Owner atau pengajuan Pending milik sendiri yang dapat dihapus.');

        $schedule->delete();

        return response()->json(['message' => 'Jadwal kalender / pengajuan berhasil dihapus!']);
    }

    public function upsertManualAttendance(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isOwner(), 403, 'Hanya Owner yang dapat mengoreksi absensi manual.');

        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
            'user_id' => ['required', 'integer'],
            'work_date' => ['required', 'date'],
            'worked_hours' => ['required', 'numeric', 'min:0', 'max:24'],
            'overtime_hours' => ['nullable', 'numeric', 'min:0', 'max:12'],
            'late_minutes' => ['nullable', 'integer', 'min:0', 'max:480'],
            'status' => ['required', 'in:present,late,absent'],
            'selfie_note' => ['nullable', 'string', 'max:120'],
        ]);

        $staff = User::where('tenant_id', $user->tenant_id)->findOrFail($validated['user_id']);
        $workDate = substr((string) $validated['work_date'], 0, 10);

        $existing = Attendance::where('user_id', $staff->id)->where('work_date', $workDate)->first();

        $attendance = Attendance::updateOrCreate(
            [
                'user_id' => $staff->id,
                'work_date' => $workDate,
            ],
            [
                'tenant_id' => $user->tenant_id,
                'branch_id' => $validated['branch_id'],
                'clock_in_at' => $existing?->clock_in_at ?? ($validated['status'] === 'absent' ? null : now()->parse($workDate.' '.($staff->shift_start ?: '08:00'))),
                'clock_out_at' => $existing?->clock_out_at ?? ($validated['status'] === 'absent' ? null : now()->parse($workDate.' '.($staff->shift_end ?: '17:00'))),
                'worked_hours' => (float) $validated['worked_hours'],
                'late_minutes' => (int) ($validated['late_minutes'] ?? 0),
                'overtime_hours' => (float) ($validated['overtime_hours'] ?? 0),
                'gps_distance_meters' => $existing?->gps_distance_meters ?? 0,
                'selfie_note' => $validated['selfie_note'] ?: 'Koreksi manual Owner',
                'status' => $validated['status'],
            ]
        );

        return response()->json([
            'message' => "Absensi {$staff->name} tanggal {$workDate} berhasil disimpan!",
            'attendance' => $attendance->load('user'),
        ]);
    }

    public function storeExpense(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
            'category' => ['required', 'in:deterjen_parfum,gas_listrik,plastik_packing,servis_mesin,operasional,ganti_rugi_klaim'],
            'title' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'integer', 'min:500'],
            'detergent_added_ml' => ['nullable', 'integer', 'min:0'],
            'paid_from_drawer' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($validated, $user) {
            $drawerShift = ! empty($validated['paid_from_drawer'])
                ? CashierShift::where('branch_id', $validated['branch_id'])->where('status', 'open')->latest()->first()
                : null;
            $drawerShift?->decrement('system_expected_cash', $validated['amount']);

            Expense::create([
                'tenant_id' => $user->tenant_id,
                'branch_id' => $validated['branch_id'],
                'created_by_user_id' => $user->id,
                'category' => $validated['category'],
                'title' => $validated['title'],
                'amount' => $validated['amount'],
                'drawer_shift_id' => $drawerShift?->id,
                'detergent_added_ml' => (int) ($validated['detergent_added_ml'] ?? 0),
                'expense_date' => now()->toDateString(),
            ]);

            if (! empty($validated['detergent_added_ml'])) {
                Branch::where('id', $validated['branch_id'])->increment('detergent_stock_ml', (int) $validated['detergent_added_ml']);
            }
        });

        return response()->json(['message' => 'Pengeluaran toko berhasil dicatat!']);
    }

    public function updateExpense(Request $request, Expense $expense)
    {
        $user = $request->user();
        abort_unless((int) $expense->tenant_id === (int) $user->tenant_id, 403);
        abort_unless(in_array($user->role, ['owner', 'admin_branch'], true), 403, 'Pengeluaran yang sudah dicatat hanya bisa diubah atau dihapus oleh Owner / Admin Cabang.');

        $validated = $request->validate([
            'category' => ['required', 'in:deterjen_parfum,gas_listrik,plastik_packing,servis_mesin,operasional,ganti_rugi_klaim'],
            'title' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'integer', 'min:500'],
            'detergent_added_ml' => ['nullable', 'integer', 'min:0'],
            'expense_date' => ['nullable', 'date'],
        ]);

        DB::transaction(function () use ($expense, $validated) {
            $oldDet = (int) ($expense->detergent_added_ml ?? 0);
            $newDet = (int) ($validated['detergent_added_ml'] ?? $oldDet);
            $delta = $newDet - $oldDet;

            if ($delta !== 0 && $expense->branch_id) {
                $branch = Branch::find($expense->branch_id);
                if ($branch) {
                    $branch->update([
                        'detergent_stock_ml' => max(0, (int) $branch->detergent_stock_ml + $delta),
                    ]);
                }
            }

            $this->openDrawerShiftOf($expense)?->decrement('system_expected_cash', (int) $validated['amount'] - (int) $expense->amount);

            $expense->update([
                'category' => $validated['category'],
                'title' => $validated['title'],
                'amount' => (int) $validated['amount'],
                'detergent_added_ml' => $newDet,
                'expense_date' => $validated['expense_date'] ?? $expense->expense_date,
            ]);
        });

        return response()->json([
            'message' => 'Pengeluaran berhasil diperbarui!',
            'expense' => $expense->fresh(),
        ]);
    }

    public function deleteExpense(Request $request, Expense $expense)
    {
        $user = $request->user();
        abort_unless((int) $expense->tenant_id === (int) $user->tenant_id, 403);
        abort_unless(in_array($user->role, ['owner', 'admin_branch'], true), 403, 'Pengeluaran yang sudah dicatat hanya bisa diubah atau dihapus oleh Owner / Admin Cabang.');

        DB::transaction(function () use ($expense) {
            $oldDet = (int) ($expense->detergent_added_ml ?? 0);
            if ($oldDet > 0 && $expense->branch_id) {
                $branch = Branch::find($expense->branch_id);
                if ($branch) {
                    $branch->update([
                        'detergent_stock_ml' => max(0, (int) $branch->detergent_stock_ml - $oldDet),
                    ]);
                }
            }

            $this->openDrawerShiftOf($expense)?->increment('system_expected_cash', (int) $expense->amount);

            $expense->delete();
        });

        return response()->json(['message' => 'Catatan pengeluaran berhasil dihapus!']);
    }

    /**
     * Shift yang lacinya membayar pengeluaran ini, selama shift itu belum ditutup.
     * Shift yang sudah ditutup tidak dikoreksi: uangnya sudah dihitung fisik saat tutup kasir.
     */
    private function openDrawerShiftOf(Expense $expense): ?CashierShift
    {
        if (! $expense->drawer_shift_id) {
            return null;
        }

        return CashierShift::whereKey($expense->drawer_shift_id)->where('status', 'open')->lockForUpdate()->first();
    }

    /**
     * Blind Cash Count: Kasir mengetik uang fisik di laci tanpa tahu angka sistem. Selisih langsung masuk Audit Log Owner!
     */
    public function closeBlindShift(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
            'actual_counted_cash' => ['required', 'integer', 'min:0'],
            'next_opening_cash' => ['required', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:200'],
        ]);
        abort_unless(in_array($user->role, ['owner', 'admin_branch', 'cashier'], true), 403, 'Hanya Owner, Admin Cabang, atau Kasir yang dapat menutup kasir.');

        // Dikunci agar klik ganda / dua perangkat tidak menutup shift yang sama dua kali (dan membuka dua shift baru).
        $diff = DB::transaction(function () use ($validated, $user) {
            $shift = CashierShift::where('branch_id', $validated['branch_id'])
                ->where('status', 'open')
                ->latest()
                ->lockForUpdate()
                ->first();
            abort_unless($shift, 409, 'Shift kasir ini sudah ditutup. Muat ulang halaman.');

            $diff = (int) $validated['actual_counted_cash'] - (int) $shift->system_expected_cash;

            $shift->update([
                'actual_counted_cash' => $validated['actual_counted_cash'],
                'difference_amount' => $diff,
                'status' => 'closed',
                'notes' => $validated['notes'] ?? null,
                'closed_at' => now(),
            ]);

            if ($diff !== 0) {
                AuditLog::create([
                    'tenant_id' => $user->tenant_id,
                    'branch_id' => $validated['branch_id'],
                    'actor_user_id' => $user->id,
                    'actor_name' => $user->name,
                    'action' => 'BLIND_SHIFT_MISMATCH',
                    'severity' => $diff < 0 ? 'critical' : 'warning',
                    'target_ref' => 'SHIFT-'.$shift->id,
                    'description' => 'Selisih Tutup Kasir: Fisik Rp '.number_format($validated['actual_counted_cash'], 0, ',', '.').' vs Sistem Rp '.number_format($shift->system_expected_cash, 0, ',', '.').' (Selisih Rp '.number_format($diff, 0, ',', '.').')',
                ]);
            }

            CashierShift::create([
                'tenant_id' => $user->tenant_id,
                'branch_id' => $validated['branch_id'],
                'cashier_user_id' => $user->id,
                'cashier_name' => $user->name,
                'opening_cash' => $validated['next_opening_cash'],
                'system_expected_cash' => $validated['next_opening_cash'],
                'status' => 'open',
                'opened_at' => now(),
            ]);

            return $diff;
        });

        return response()->json([
            'message' => $diff === 0
                ? 'Mantap! Uang fisik laci COCOK 100% dengan catatan sistem.'
                : 'Shift ditutup. Terdapat selisih Rp '.number_format($diff, 0, ',', '.').' yang telah dilaporkan ke Owner.',
            'difference' => $diff,
        ]);
    }

    public function storeStaff(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isOwner(), 403);

        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', 'in:admin_branch,cashier,production,courier'],
            'password' => ['required', 'string', 'min:6'],
            'base_salary' => ['required', 'integer', 'min:0'],
            'daily_meal_allowance' => ['required', 'integer', 'min:0'],
            'overtime_rate_per_hour' => ['nullable', 'integer', 'min:0'],
            'late_penalty_per_occurrence' => ['nullable', 'integer', 'min:0'],
            'courier_commission_per_trip' => ['nullable', 'integer', 'min:0'],
            'shift_start' => ['nullable', 'string', 'max:10'],
            'shift_end' => ['nullable', 'string', 'max:10'],
            'weekly_day_off' => ['nullable', 'string', 'max:20'],
            'join_date' => ['nullable', 'date'],
        ]);

        $staff = User::create([
            'tenant_id' => $user->tenant_id,
            'branch_id' => $validated['branch_id'],
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'role' => $validated['role'],
            'password' => $validated['password'],
            'base_salary' => $validated['base_salary'],
            'daily_meal_allowance' => $validated['daily_meal_allowance'],
            'overtime_rate_per_hour' => $validated['overtime_rate_per_hour'] ?? 10000,
            'late_penalty_per_occurrence' => $validated['late_penalty_per_occurrence'] ?? 0,
            'courier_commission_per_trip' => $validated['courier_commission_per_trip'] ?? 3000,
            'shift_start' => $validated['shift_start'] ?? '08:00',
            'shift_end' => $validated['shift_end'] ?? '17:00',
            'weekly_day_off' => $validated['weekly_day_off'] ?? 'Minggu',
            'join_date' => $validated['join_date'] ?? now()->toDateString(),
            'is_active' => true,
        ]);

        return response()->json(['message' => 'Akun karyawan berhasil dibuat!', 'staff' => $staff], 201);
    }

    public function updateStaff(Request $request, User $staff)
    {
        $user = $request->user();
        abort_unless($user->isOwner() && (int) $staff->tenant_id === (int) $user->tenant_id, 403);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', 'in:admin_branch,cashier,production,courier'],
            'password' => ['nullable', 'string', 'min:6'],
            'base_salary' => ['required', 'integer', 'min:0'],
            'daily_meal_allowance' => ['required', 'integer', 'min:0'],
            'overtime_rate_per_hour' => ['nullable', 'integer', 'min:0'],
            'late_penalty_per_occurrence' => ['nullable', 'integer', 'min:0'],
            'courier_commission_per_trip' => ['nullable', 'integer', 'min:0'],
            'shift_start' => ['nullable', 'string', 'max:10'],
            'shift_end' => ['nullable', 'string', 'max:10'],
            'weekly_day_off' => ['nullable', 'string', 'max:20'],
            'join_date' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $updates = [
            'branch_id' => $validated['branch_id'] ?? $staff->branch_id,
            'name' => $validated['name'],
            'phone' => $validated['phone'] ?? $staff->phone,
            'role' => $validated['role'],
            'base_salary' => $validated['base_salary'],
            'daily_meal_allowance' => $validated['daily_meal_allowance'],
            'overtime_rate_per_hour' => $validated['overtime_rate_per_hour'] ?? 10000,
            'late_penalty_per_occurrence' => $validated['late_penalty_per_occurrence'] ?? 0,
            'courier_commission_per_trip' => $validated['courier_commission_per_trip'] ?? 3000,
            'shift_start' => $validated['shift_start'] ?? '08:00',
            'shift_end' => $validated['shift_end'] ?? '17:00',
            'weekly_day_off' => $validated['weekly_day_off'] ?? 'Minggu',
            'join_date' => $validated['join_date'] ?? $staff->join_date,
            'is_active' => $validated['is_active'] ?? $staff->is_active,
        ];

        if (! empty($validated['password'])) {
            $updates['password'] = $validated['password'];
        }

        $staff->update($updates);

        return response()->json(['message' => "Data {$staff->name} berhasil diperbarui!", 'staff' => $staff->fresh()]);
    }

    public function storeLoan(Request $request)
    {
        abort_unless($request->user()->isOwner(), 403);

        $validated = $request->validate([
            'user_id' => ['required', 'integer'],
            'amount' => ['required', 'integer', 'min:10000'],
            'monthly_installment' => ['nullable', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'max:150'],
        ]);

        $staff = User::where('tenant_id', $request->user()->tenant_id)->findOrFail($validated['user_id']);

        EmployeeLoan::create([
            'tenant_id' => $staff->tenant_id,
            'user_id' => $staff->id,
            'amount' => $validated['amount'],
            'remaining_amount' => $validated['amount'],
            'monthly_installment' => (int) ($validated['monthly_installment'] ?? 0),
            'reason' => $validated['reason'],
            'loan_date' => now()->toDateString(),
            'is_settled' => false,
        ]);

        return response()->json(['message' => 'Kasbon karyawan tercatat & siap diperhitungkan di rekap gaji.']);
    }

    public function updateLoan(Request $request, EmployeeLoan $loan)
    {
        $owner = $request->user();
        abort_unless($owner->isOwner() && (int) $loan->tenant_id === (int) $owner->tenant_id, 403);

        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:10000'],
            'remaining_amount' => ['nullable', 'integer', 'min:0'],
            'monthly_installment' => ['nullable', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'max:150'],
        ]);

        $remaining = min(
            (int) $validated['amount'],
            max(0, (int) ($validated['remaining_amount'] ?? $loan->remaining_amount))
        );

        $loan->update([
            'amount' => (int) $validated['amount'],
            'remaining_amount' => $remaining,
            'monthly_installment' => (int) ($validated['monthly_installment'] ?? 0),
            'reason' => $validated['reason'],
            'is_settled' => $remaining === 0,
        ]);

        return response()->json([
            'message' => 'Data kasbon karyawan berhasil diperbarui!',
            'loan' => $loan->fresh('user'),
        ]);
    }

    public function deleteLoan(Request $request, EmployeeLoan $loan)
    {
        $owner = $request->user();
        abort_unless($owner->isOwner() && (int) $loan->tenant_id === (int) $owner->tenant_id, 403);

        $loan->delete();

        return response()->json(['message' => 'Catatan kasbon berhasil dihapus!']);
    }

    public function payLoanInstallment(Request $request, EmployeeLoan $loan)
    {
        abort_unless($request->user()->isOwner(), 403);

        $validated = $request->validate([
            'amount_paid' => ['required', 'integer', 'min:1000'],
        ]);

        $newRemaining = max(0, (int) $loan->remaining_amount - (int) $validated['amount_paid']);
        $loan->update([
            'remaining_amount' => $newRemaining,
            'is_settled' => $newRemaining === 0,
        ]);

        return response()->json([
            'message' => $newRemaining === 0
                ? 'Kasbon telah dilunasi!'
                : 'Pembayaran cicilan kasbon berhasil dicatat.',
            'loan' => $loan->fresh('user'),
        ]);
    }

    public function generatePayroll(Request $request)
    {
        $owner = $request->user();
        abort_unless($owner->isOwner(), 403);

        $period = $request->input('period_label', now()->format('Y-m'));
        $staffList = User::where('tenant_id', $owner->tenant_id)
            ->where('role', '!=', 'owner')
            ->where('is_active', true)
            ->get();

        $created = [];
        DB::transaction(function () use ($staffList, $period, $owner, &$created) {
            foreach ($staffList as $staff) {
                $attRows = Attendance::where('user_id', $staff->id)
                    ->where('work_date', 'like', $period.'%')
                    ->get();

                $daysPresent = $attRows->where('status', '!=', 'absent')->count();
                $lateOccurrences = $attRows->where('late_minutes', '>', 0)->count();
                $overtimeHours = (float) $attRows->sum('overtime_hours');
                $overtimePay = (int) round($overtimeHours * ($staff->overtime_rate_per_hour ?: 10000));
                $penaltyTotal = $lateOccurrences * (int) ($staff->late_penalty_per_occurrence ?? 0);

                $prodComm = (int) OrderProcessLog::where('handled_by_user_id', $staff->id)
                    ->where('completed_at', 'like', $period.'%')
                    ->sum('commission_earned_rp');

                $courierComm = (int) Delivery::where('courier_user_id', $staff->id)
                    ->where('status', 'completed')
                    ->where('completed_at', 'like', $period.'%')
                    ->sum('courier_commission_rp');

                $activeLoans = EmployeeLoan::where('user_id', $staff->id)
                    ->where('is_settled', false)
                    ->get();

                $plannedLoanDeduct = $activeLoans->sum(function (EmployeeLoan $l) {
                    $inst = (int) $l->monthly_installment;

                    return $inst > 0 ? min((int) $l->remaining_amount, $inst) : (int) $l->remaining_amount;
                });

                $mealTotal = $daysPresent * (int) $staff->daily_meal_allowance;
                $gross = (int) $staff->base_salary + $mealTotal + $overtimePay + $prodComm + $courierComm;
                $loanDeduct = min($plannedLoanDeduct, (int) round($gross * 0.5));
                $net = max(0, $gross - $penaltyTotal - $loanDeduct);

                $payroll = Payroll::updateOrCreate(
                    [
                        'tenant_id' => $owner->tenant_id,
                        'user_id' => $staff->id,
                        'period_label' => $period,
                    ],
                    [
                        'branch_id' => $staff->branch_id,
                        'days_present' => $daysPresent,
                        'overtime_hours' => $overtimeHours,
                        'base_salary_amount' => $staff->base_salary,
                        'meal_allowance_total' => $mealTotal,
                        'overtime_pay_total' => $overtimePay,
                        'production_commission_total' => $prodComm,
                        'courier_commission_total' => $courierComm,
                        'loan_deduction' => $loanDeduct,
                        'penalty_deduction' => $penaltyTotal,
                        'net_take_home_pay' => $net,
                        'status' => 'rekap',
                    ]
                );

                $created[] = $payroll->load('user');
            }
        });

        return response()->json([
            'message' => 'Slip gaji otomatis untuk '.count($created)." karyawan periode {$period} berhasil dihitung!",
            'payrolls' => $created,
        ]);
    }

    public function markPayrollPaid(Request $request, Payroll $payroll)
    {
        abort_unless($request->user()->isOwner(), 403);

        DB::transaction(function () use ($payroll) {
            // Dikunci & dicek ulang di dalam transaksi agar klik ganda tidak memotong kasbon dua kali.
            $payroll = Payroll::lockForUpdate()->findOrFail($payroll->id);
            if ($payroll->status === 'paid') {
                return;
            }

            $payroll->update([
                'status' => 'paid',
                'paid_at' => now(),
            ]);

            $toDeduct = (int) $payroll->loan_deduction;
            if ($toDeduct > 0) {
                $loans = EmployeeLoan::where('user_id', $payroll->user_id)
                    ->where('is_settled', false)
                    ->orderBy('id')
                    ->get();

                foreach ($loans as $loan) {
                    if ($toDeduct <= 0) {
                        break;
                    }
                    $cut = min((int) $loan->remaining_amount, $toDeduct);
                    $rem = max(0, (int) $loan->remaining_amount - $cut);
                    $loan->update([
                        'remaining_amount' => $rem,
                        'is_settled' => $rem === 0,
                    ]);
                    $toDeduct -= $cut;
                }
            }
        });

        return response()->json([
            'message' => 'Slip gaji ditandai SUDAH DIBAYAR & potongan kasbon diperbarui.',
            'payroll' => $payroll->fresh('user'),
        ]);
    }

    /**
     * Auto-Payment Tagihan Langganan SaaS (100rb / 500rb / Tahunan / Token WA)
     */
    public function createSubscriptionInvoice(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isOwner(), 403);

        $validated = $request->validate([
            'package_code' => ['required', 'in:umkm_100k,juragan_500k,yearly_1000k,wa_topup_100'],
            'payment_method' => ['nullable', 'in:qris,va_bca,ewallet'],
        ]);

        $catalog = [
            'umkm_100k' => ['amount' => 100000, 'months' => 1, 'tokens' => 0, 'label' => 'Paket UMKM 1 Bulan'],
            'juragan_500k' => ['amount' => 500000, 'months' => 1, 'tokens' => 100, 'label' => 'Paket Juragan 1 Bulan'],
            'yearly_1000k' => ['amount' => 1000000, 'months' => 12, 'tokens' => 100, 'label' => 'Paket UMKM 12 Bulan'],
            'wa_topup_100' => ['amount' => 50000, 'months' => 0, 'tokens' => 100, 'label' => 'Top Up 100 Token WA'],
        ];

        if (in_array($validated['package_code'], ['umkm_100k', 'yearly_1000k'], true)) {
            $branchCount = Branch::count();
            abort_if($branchCount > 3, 422, "Toko Anda memiliki {$branchCount} cabang. Perpanjang dengan Paket Juragan agar semua cabang tetap aktif.");
        }

        // Link bayar Duitku berlaku 60 menit (expiryPeriod): tagihan lama ditandai kedaluwarsa,
        // dan tagihan paket yang sama yang masih berlaku dipakai ulang agar tidak menumpuk.
        SubscriptionInvoice::where('status', 'pending')
            ->whereNotNull('payment_url')
            ->where('created_at', '<', now()->subMinutes(60))
            ->update(['status' => 'expired']);

        $reusable = SubscriptionInvoice::where('status', 'pending')
            ->where('type', $validated['package_code'])
            ->whereNotNull('payment_url')
            ->where('created_at', '>=', now()->subMinutes(50))
            ->latest('id')
            ->first();

        if ($reusable) {
            return response()->json([
                'message' => 'Melanjutkan tagihan yang sudah dibuat. Mengarahkan ke halaman pembayaran Duitku...',
                'invoice' => $reusable,
            ]);
        }

        $chosen = $catalog[$validated['package_code']];
        $invoiceNumber = 'SUB-'.now()->format('Ym').'-'.strtoupper(Str::random(8));
        $paymentReference = 'PG-SIM-'.strtoupper(Str::random(8));
        $paymentUrl = null;

        if (config('services.duitku.merchant_code')) {
            $duitku = $this->createDuitkuInvoice($user, $invoiceNumber, $chosen['label'], $chosen['amount']);
            abort_unless($duitku, 502, 'Gagal membuat tagihan di Duitku. Silakan coba lagi beberapa saat.');
            [$paymentReference, $paymentUrl] = $duitku;
        }

        $inv = SubscriptionInvoice::create([
            'tenant_id' => $user->tenant_id,
            'invoice_number' => $invoiceNumber,
            'type' => $validated['package_code'],
            'amount' => $chosen['amount'],
            'months_added' => $chosen['months'],
            'wa_tokens_added' => $chosen['tokens'],
            'payment_method' => $validated['payment_method'] ?? 'qris',
            'payment_reference' => $paymentReference,
            'payment_url' => $paymentUrl,
            'status' => 'pending',
        ]);

        return response()->json([
            'message' => $paymentUrl ? 'Tagihan dibuat! Mengarahkan ke halaman pembayaran Duitku...' : 'Tagihan simulasi berhasil dibuat!',
            'invoice' => $inv,
        ], 201);
    }

    /**
     * Duitku POP Create Invoice (https://docs.duitku.com/pop/id/). Pelanggan memilih metode bayar di halaman Duitku.
     *
     * @return array{0: string, 1: string}|null [reference, paymentUrl]
     */
    private function createDuitkuInvoice(User $user, string $invoiceNumber, string $packageLabel, int $amount): ?array
    {
        $merchantCode = config('services.duitku.merchant_code');
        $timestamp = (string) round(microtime(true) * 1000);
        $host = config('services.duitku.sandbox') ? 'https://api-sandbox.duitku.com' : 'https://api-prod.duitku.com';
        $productDetails = 'KapanSaja Laundry - '.$packageLabel;

        $response = Http::timeout(20)
            ->withHeaders([
                'x-duitku-timestamp' => $timestamp,
                'x-duitku-merchantcode' => $merchantCode,
                'x-duitku-signature' => hash_hmac('sha256', $merchantCode.$timestamp, config('services.duitku.api_key')),
            ])
            ->post("{$host}/api/merchant/createInvoice", [
                'paymentAmount' => $amount,
                'merchantOrderId' => $invoiceNumber,
                'productDetails' => $productDetails,
                'email' => $user->email,
                'phoneNumber' => (string) $user->phone,
                'customerVaName' => Str::limit($user->name, 20, ''),
                'merchantUserInfo' => $user->email,
                'itemDetails' => [['name' => Str::limit($productDetails, 50, ''), 'price' => $amount, 'quantity' => 1]],
                'callbackUrl' => route('payments.duitku.callback'),
                'returnUrl' => route('workspace'),
                'expiryPeriod' => 60,
            ]);

        if (! $response->successful() || ! $response->json('paymentUrl')) {
            report(new \RuntimeException("Duitku createInvoice gagal [{$response->status()}]: {$response->body()}"));

            return null;
        }

        return [$response->json('reference'), $response->json('paymentUrl')];
    }

    /**
     * Belum ada webhook payment gateway: hanya Superuser yang boleh memverifikasi pembayaran.
     * Owner hanya boleh "Simulasi Bayar" di environment local/testing.
     */
    public function confirmSubscriptionPayment(Request $request, SubscriptionInvoice $invoice)
    {
        $user = $request->user();
        abort_unless(
            $user->isSuperuser() || ($user->isOwner() && app()->environment('local', 'testing')),
            403,
            'Pembayaran hanya dapat diverifikasi oleh Superuser Platform.'
        );

        $invoice->markAsPaid();

        return response()->json(['message' => 'Pembayaran terverifikasi otomatis! Paket & kuota cabang telah aktif.']);
    }

    public function financialLedger(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isOwner(), 403, 'Hanya Owner yang dapat melihat laporan keuangan & mutasi.');

        $todayStr = now()->toDateString();
        $defaultFrom = now()->startOfMonth()->toDateString();

        $rawFrom = (string) $request->query('date_from', $defaultFrom);
        $rawTo = (string) $request->query('date_to', $todayStr);
        $dateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawFrom) ? $rawFrom : $defaultFrom;
        $dateTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawTo) ? $rawTo : $todayStr;
        if ($dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $branchParam = (string) $request->query('branch_id', 'all');
        $branches = Branch::orderByDesc('is_main')->orderBy('id')->get();
        $branchMap = $branches->keyBy('id');
        $branchFilter = ($branchParam !== '' && $branchParam !== 'all' && $branchMap->has((int) $branchParam))
            ? (int) $branchParam
            : null;

        $startAt = now()->parse($dateFrom)->startOfDay();
        $endAt = now()->parse($dateTo)->endOfDay();

        $orders = Order::with(['items', 'customer', 'branch', 'complaints'])
            ->when($branchFilter, fn ($q) => $q->where('branch_id', $branchFilter))
            ->where(function ($q) use ($startAt, $endAt) {
                $q->whereBetween('created_at', [$startAt, $endAt])
                    ->orWhereBetween('paid_at', [$startAt, $endAt]);
            })
            ->latest()
            ->limit(500)
            ->get();

        $expenses = Expense::when($branchFilter, fn ($q) => $q->where('branch_id', $branchFilter))
            ->whereBetween('expense_date', [$dateFrom, $dateTo])
            ->latest('expense_date')
            ->latest('id')
            ->limit(500)
            ->get();

        $paidPayrolls = Payroll::with('user')
            ->where('status', 'paid')
            ->when($branchFilter, fn ($q) => $q->where('branch_id', $branchFilter))
            ->whereBetween('paid_at', [$startAt, $endAt])
            ->latest('paid_at')
            ->get();

        $shifts = CashierShift::where('status', 'closed')
            ->when($branchFilter, fn ($q) => $q->where('branch_id', $branchFilter))
            ->whereBetween('closed_at', [$startAt, $endAt])
            ->latest('closed_at')
            ->limit(100)
            ->get();

        $auditLogs = AuditLog::whereBetween('created_at', [$startAt, $endAt])
            ->latest()
            ->limit(150)
            ->get();

        // Uang isi saldo deposit benar-benar diterima saat top-up, bukan saat saldonya dipakai bayar nota.
        $depositTopups = DepositTransaction::with('customer:id,name')
            ->where('type', 'topup')
            ->when($branchFilter, fn ($q) => $q->where('branch_id', $branchFilter))
            ->whereBetween('created_at', [$startAt, $endAt])
            ->latest()
            ->limit(500)
            ->get();

        $paidOrders = $orders->filter(function (Order $o) use ($startAt, $endAt) {
            if ($o->payment_status !== 'paid' || $o->process_status === 'voided') {
                return false;
            }
            $effectiveAt = $o->paid_at ?? $o->created_at;

            return $effectiveAt && $effectiveAt->between($startAt, $endAt);
        });

        $unpaidOrders = $orders->filter(function (Order $o) use ($startAt, $endAt) {
            return in_array($o->payment_status, ['unpaid', 'b2b_billed'], true)
                && $o->process_status !== 'voided'
                && $o->created_at
                && $o->created_at->between($startAt, $endAt);
        });

        $voidedOrders = $orders->filter(function (Order $o) use ($startAt, $endAt) {
            return $o->process_status === 'voided'
                && $o->created_at
                && $o->created_at->between($startAt, $endAt);
        });

        $byMethod = [
            'cash' => 0,
            'qris_toko' => 0,
            'transfer' => 0,
            'deposit' => 0,
            'other' => 0,
        ];
        foreach ($paidOrders as $o) {
            $method = $o->payment_method ?: 'cash';
            if ($method === 'deposit_rp') {
                $method = 'deposit';
            }
            if ($method === 'cod') {
                $method = 'cash';
            }
            if (array_key_exists($method, $byMethod)) {
                $byMethod[$method] += (int) $o->total_amount;
            } else {
                $byMethod['other'] += (int) $o->total_amount;
            }
        }

        $expensesByCategory = $expenses
            ->groupBy('category')
            ->map(fn ($rows, $cat) => [
                'category' => $cat,
                'count' => $rows->count(),
                'total' => (int) $rows->sum('amount'),
            ])
            ->sortByDesc('total')
            ->values();

        $targetBranches = $branchFilter
            ? $branches->where('id', $branchFilter)
            : $branches;

        // Nota yang dibayar pakai deposit bukan uang masuk baru (uangnya sudah dihitung saat top-up).
        $cashPaidOrders = $paidOrders->where('payment_method', '!=', 'deposit_rp');

        $branchBreakdown = $targetBranches->map(function (Branch $b) use ($paidOrders, $cashPaidOrders, $depositTopups, $expenses, $paidPayrolls, $orders) {
            $bRev = (int) $paidOrders->where('branch_id', $b->id)->sum('total_amount');
            $bCashIn = (int) $cashPaidOrders->where('branch_id', $b->id)->sum('total_amount')
                + (int) $depositTopups->where('branch_id', $b->id)->sum('amount_rp');
            $bExp = (int) $expenses->where('branch_id', $b->id)->sum('amount');
            $bPay = (int) $paidPayrolls->where('branch_id', $b->id)->sum('net_take_home_pay');

            return [
                'branch_id' => $b->id,
                'branch_name' => $b->name,
                'paid_revenue' => $bRev,
                'expenses_total' => $bExp,
                'payroll_paid_total' => $bPay,
                'net_cashflow' => $bCashIn - ($bExp + $bPay),
                'orders_count' => $orders->where('branch_id', $b->id)->where('process_status', '!=', 'voided')->count(),
            ];
        })->values();

        $transactions = $orders->map(function (Order $o) use ($branchMap) {
            $arr = $o->toArray();
            $arr['tracking_url'] = url('/nota/'.$o->public_tracking_token);
            $arr['branch_name'] = $branchMap->get($o->branch_id)?->name ?? 'Cabang';

            return $arr;
        })->values();

        $txMap = $transactions->keyBy('id');

        $rawMutations = [];
        foreach ($cashPaidOrders as $o) {
            $effAt = $o->paid_at ?? $o->created_at;
            $rawMutations[] = [
                'id' => "ord-{$o->id}",
                'type' => 'in',
                'source' => 'order',
                'occurred_at' => $effAt?->toIso8601String() ?? now()->toIso8601String(),
                'date' => $effAt?->toDateString() ?? $dateTo,
                'ref_code' => $o->invoice_code,
                'description' => 'Pembayaran Nota: '.($o->customer?->name ?? 'Pelanggan'),
                'category_label' => 'Pembayaran Laundry',
                'payment_method' => $o->payment_method ?: 'cash',
                'branch_id' => $o->branch_id,
                'branch_name' => $branchMap->get($o->branch_id)?->name ?? 'Cabang',
                'amount' => (int) $o->total_amount,
                'order' => $txMap->get($o->id),
            ];
        }

        foreach ($depositTopups as $t) {
            $rawMutations[] = [
                'id' => "dep-{$t->id}",
                'type' => 'in',
                'source' => 'deposit_topup',
                'occurred_at' => $t->created_at->toIso8601String(),
                'date' => $t->created_at->toDateString(),
                'ref_code' => "DEP-{$t->id}",
                'description' => 'Isi Saldo Deposit: '.($t->customer?->name ?? 'Pelanggan'),
                'category_label' => 'Isi Saldo Deposit',
                'payment_method' => $t->payment_method ?: 'cash',
                'branch_id' => $t->branch_id,
                'branch_name' => $branchMap->get($t->branch_id)?->name ?? 'Cabang',
                'amount' => (int) $t->amount_rp,
                'order' => null,
            ];
        }

        foreach ($expenses as $e) {
            $dtStr = (string) $e->expense_date;
            $occurredIso = $e->created_at && $e->created_at->toDateString() === $dtStr
                ? $e->created_at->toIso8601String()
                : "{$dtStr}T12:00:00+00:00";
            $rawMutations[] = [
                'id' => "exp-{$e->id}",
                'type' => 'out',
                'source' => 'expense',
                'occurred_at' => $occurredIso,
                'date' => $dtStr,
                'ref_code' => "EXP-{$e->id}",
                'description' => $e->title,
                'category_label' => $e->category,
                'payment_method' => 'cash_or_owner',
                'branch_id' => $e->branch_id,
                'branch_name' => $branchMap->get($e->branch_id)?->name ?? 'Cabang',
                'amount' => (int) $e->amount,
                'order' => null,
            ];
        }

        foreach ($paidPayrolls as $p) {
            $effAt = $p->paid_at ?? $p->updated_at ?? now();
            $rawMutations[] = [
                'id' => "pay-{$p->id}",
                'type' => 'out',
                'source' => 'payroll',
                'occurred_at' => $effAt->toIso8601String(),
                'date' => $effAt->toDateString(),
                'ref_code' => "GAJI-{$p->period_label}",
                'description' => 'Gaji Karyawan: '.($p->user?->name ?? 'Staf'),
                'category_label' => 'payroll',
                'payment_method' => 'payroll',
                'branch_id' => $p->branch_id,
                'branch_name' => $branchMap->get($p->branch_id)?->name ?? 'Cabang',
                'amount' => (int) $p->net_take_home_pay,
                'order' => null,
            ];
        }

        usort($rawMutations, fn (array $a, array $b) => strcmp($a['occurred_at'], $b['occurred_at']));

        $running = 0;
        $dailyMap = [];
        foreach ($rawMutations as &$row) {
            if ($row['type'] === 'in') {
                $running += $row['amount'];
            } else {
                $running -= $row['amount'];
            }
            $row['running_balance'] = $running;

            $dKey = $row['date'];
            if (! isset($dailyMap[$dKey])) {
                $dailyMap[$dKey] = ['date' => $dKey, 'cash_in' => 0, 'cash_out' => 0, 'net' => 0];
            }
            if ($row['type'] === 'in') {
                $dailyMap[$dKey]['cash_in'] += $row['amount'];
            } else {
                $dailyMap[$dKey]['cash_out'] += $row['amount'];
            }
            $dailyMap[$dKey]['net'] = $dailyMap[$dKey]['cash_in'] - $dailyMap[$dKey]['cash_out'];
        }
        unset($row);

        ksort($dailyMap);
        $mutationsDesc = array_reverse($rawMutations);

        $paidRevenue = (int) $paidOrders->sum('total_amount');
        $depositTopupTotal = (int) $depositTopups->sum('amount_rp');
        $depositPaidRevenue = $paidRevenue - (int) $cashPaidOrders->sum('total_amount');
        $expensesTotal = (int) $expenses->sum('amount');
        $payrollPaidTotal = (int) $paidPayrolls->sum('net_take_home_pay');
        $totalOut = $expensesTotal + $payrollPaidTotal;

        $shiftsData = $shifts->map(function (CashierShift $s) use ($branchMap) {
            $arr = $s->toArray();
            $arr['branch_name'] = $branchMap->get($s->branch_id)?->name ?? 'Cabang';

            return $arr;
        })->values();

        return response()->json([
            'filters' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'branch_id' => $branchFilter ?? 'all',
            ],
            'summary' => [
                'paid_revenue' => $paidRevenue,
                'expenses_total' => $expensesTotal,
                'payroll_paid_total' => $payrollPaidTotal,
                'total_cash_out' => $totalOut,
                'net_cashflow' => $paidRevenue - $depositPaidRevenue + $depositTopupTotal - $totalOut,
                'deposit_topup_total' => $depositTopupTotal,
                'deposit_paid_revenue' => $depositPaidRevenue,
                'unpaid_receivables' => (int) $unpaidOrders->sum('total_amount'),
                'voided_total' => (int) $voidedOrders->sum('total_amount'),
                'voided_count' => $voidedOrders->count(),
                'orders_count' => $orders->where('process_status', '!=', 'voided')->count(),
                'paid_orders_count' => $paidOrders->count(),
                'unpaid_orders_count' => $unpaidOrders->count(),
                'total_weight_kg' => round((float) $orders->where('process_status', '!=', 'voided')->sum('total_weight_kg'), 2),
                'total_pieces' => (int) $orders->where('process_status', '!=', 'voided')->sum('total_pieces'),
                'shifts_diff_total' => (int) $shifts->sum('difference_amount'),
            ],
            'by_payment_method' => $byMethod,
            'expenses_by_category' => $expensesByCategory,
            'branch_breakdown' => $branchBreakdown,
            'daily_trend' => array_values($dailyMap),
            'mutations' => $mutationsDesc,
            'transactions' => $transactions,
            'shifts' => $shiftsData,
            'audit_logs' => $auditLogs,
        ]);
    }

    public function leaveImpersonation(Request $request)
    {
        $superId = $request->session()->pull('impersonator_superuser_id');
        $request->session()->forget('impersonator_superuser_name');

        $superuser = $superId
            ? User::where('id', $superId)->where('role', 'superuser')->where('is_active', true)->first()
            : null;

        abort_unless($superuser, 403, 'Tidak ada sesi Mode Support Superuser yang aktif.');

        Auth::login($superuser);

        return response()->json([
            'message' => 'Berhasil kembali ke akun Superuser!',
        ]);
    }
}
