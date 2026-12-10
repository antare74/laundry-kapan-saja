<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\EmployeeLoan;
use App\Models\Expense;
use App\Models\Guide;
use App\Models\Order;
use App\Models\OrderComplaint;
use App\Models\Payroll;
use App\Models\ServicePackage;
use App\Models\StaffSchedule;
use App\Models\SubscriptionInvoice;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class WorkspaceApiController extends Controller
{
    public function bootstrap(Request $request)
    {
        $user = $request->user();
        $guides = Guide::where('is_published', true)->orderBy('sort_order')->get();
        $announcements = Announcement::where('is_active', true)->latest()->limit(5)->get();

        if ($user->isSuperuser()) {
            $rawTenants = Tenant::withCount([
                'branches',
                'users',
                'invoices as paid_invoices_count' => fn ($q) => $q->where('status', 'paid'),
            ])->latest()->get();
            $tenantNameMap = $rawTenants->pluck('name', 'id');

            // Satu query agregat untuk semua tenant (bukan 4 query per tenant).
            $orderStats = Order::groupBy('tenant_id')
                ->selectRaw("tenant_id,
                    SUM(CASE WHEN process_status != 'voided' THEN 1 ELSE 0 END) AS orders_count,
                    SUM(CASE WHEN payment_status = 'paid' AND process_status != 'voided' THEN total_amount ELSE 0 END) AS paid_revenue,
                    SUM(CASE WHEN process_status NOT IN ('ready', 'completed', 'voided') AND due_at IS NOT NULL AND due_at < ? THEN 1 ELSE 0 END) AS overdue_orders_count", [now()])
                ->get()
                ->keyBy('tenant_id');
            $openComplaintCounts = OrderComplaint::whereIn('status', ['open', 'investigating'])
                ->groupBy('tenant_id')
                ->selectRaw('tenant_id, COUNT(*) AS aggregate')
                ->pluck('aggregate', 'tenant_id');

            $tenants = $rawTenants->map(function (Tenant $t) use ($orderStats, $openComplaintCounts) {
                $stats = $orderStats->get($t->id);

                $arr = $t->toArray();
                $arr['days_remaining'] = $t->subscription_ends_at
                    ? max(0, (int) now()->diffInDays($t->subscription_ends_at, false))
                    : 0;
                $arr['orders_count'] = (int) ($stats->orders_count ?? 0);
                $arr['paid_revenue'] = (int) ($stats->paid_revenue ?? 0);
                $arr['open_complaints_count'] = (int) ($openComplaintCounts[$t->id] ?? 0);
                $arr['overdue_orders_count'] = (int) ($stats->overdue_orders_count ?? 0);

                return $arr;
            })->values();

            $invoices = SubscriptionInvoice::withoutGlobalScopes()->with('tenant')->latest()->limit(50)->get();
            $paidMrr = $rawTenants->where('status', 'active')->sum(function (Tenant $t) {
                if ($t->trial_ends_at && $t->trial_ends_at->isFuture() && $t->paid_invoices_count === 0) {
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
            'payments_enabled' => (bool) config('services.duitku.enabled'),
            'support_email' => config('app.support_email'),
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
            'wa_auto_notify' => ['nullable', 'boolean'],
            'owner_pin' => ['nullable', 'digits_between:4,6'],
            'parfum_options' => ['nullable', 'array', 'max:20'],
            'parfum_options.*' => ['string', 'max:60'],
            'landing_config' => ['nullable', 'array'],
            'landing_config.hero_badge' => ['nullable', 'string', 'max:60'],
            'landing_config.promo_banner' => ['nullable', 'string', 'max:160'],
            'landing_config.layout_style' => ['nullable', 'in:modern,bold,warm'],
            'landing_config.highlights' => ['nullable', 'array', 'max:6'],
            'landing_config.highlights.*' => ['string', 'max:80'],
            'landing_config.show_order_calculator' => ['nullable', 'boolean'],
            'landing_config.show_testimonials' => ['nullable', 'boolean'],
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

        foreach (['landing_enabled', 'wa_auto_notify'] as $flag) {
            if (array_key_exists($flag, $validated)) {
                $updates[$flag] = (bool) $validated[$flag];
            }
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

        if (array_key_exists('landing_config', $validated)) {
            $cfg = $validated['landing_config'] ?? [];
            $cleanHighlights = array_values(array_unique(array_filter(array_map(
                static fn ($h) => trim((string) $h),
                $cfg['highlights'] ?? []
            ))));
            $updates['landing_config_json'] = [
                'hero_badge' => trim((string) ($cfg['hero_badge'] ?? '')),
                'promo_banner' => trim((string) ($cfg['promo_banner'] ?? '')),
                'layout_style' => $cfg['layout_style'] ?? 'modern',
                'highlights' => array_slice($cleanHighlights, 0, 6),
                'show_order_calculator' => (bool) ($cfg['show_order_calculator'] ?? true),
                'show_testimonials' => (bool) ($cfg['show_testimonials'] ?? true),
            ];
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
