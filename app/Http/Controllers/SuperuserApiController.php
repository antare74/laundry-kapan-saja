<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Guide;
use App\Models\Order;
use App\Models\OrderComplaint;
use App\Models\ServicePackage;
use App\Models\SubscriptionInvoice;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SuperuserApiController extends Controller
{
    private function guardSuperuser(Request $request): void
    {
        abort_unless($request->user()?->isSuperuser(), 403, 'Akses khusus Superuser Platform.');
    }

    public function updateTenant(Request $request, Tenant $tenant)
    {
        $this->guardSuperuser($request);

        $validated = $request->validate([
            'status' => ['required', 'in:active,grace_period,suspended'],
            'plan' => ['required', 'in:umkm_100k,juragan_500k'],
            'extend_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'bonus_wa_tokens' => ['nullable', 'integer', 'min:0', 'max:5000'],
            'name' => ['nullable', 'string', 'max:120'],
            'owner_name' => ['nullable', 'string', 'max:100'],
            'phone_wa' => ['nullable', 'string', 'max:30'],
            'max_branches' => ['nullable', 'integer', 'min:1', 'max:100'],
            'reset_owner_pin' => ['nullable', 'digits_between:4,6'],
        ]);

        $maxBranches = ! empty($validated['max_branches'])
            ? (int) $validated['max_branches']
            : ($validated['plan'] === 'juragan_500k' ? 15 : 3);

        $endsAt = $tenant->subscription_ends_at ?? now();
        if (! empty($validated['extend_days'])) {
            $endsAt = ($endsAt->isFuture() ? $endsAt : now())->copy()->addDays((int) $validated['extend_days']);
        }

        $updates = [
            'status' => $validated['status'],
            'plan' => $validated['plan'],
            'max_branches' => $maxBranches,
            'subscription_ends_at' => $endsAt,
            'wa_token_balance' => $tenant->wa_token_balance + (int) ($validated['bonus_wa_tokens'] ?? 0),
        ];

        if (! empty($validated['name'])) {
            $updates['name'] = $validated['name'];
        }
        if (! empty($validated['owner_name'])) {
            $updates['owner_name'] = $validated['owner_name'];
        }
        if (array_key_exists('phone_wa', $validated) && $validated['phone_wa'] !== null) {
            $updates['phone_wa'] = $validated['phone_wa'];
        }
        if (! empty($validated['reset_owner_pin'])) {
            $updates['owner_pin_hash'] = Hash::make($validated['reset_owner_pin']);
        }

        $tenant->update($updates);

        AuditLog::create([
            'tenant_id' => $tenant->id,
            'actor_user_id' => $request->user()->id,
            'actor_name' => $request->user()->name.' (Superuser)',
            'action' => 'SUPERUSER_TENANT_UPDATED',
            'severity' => 'warning',
            'target_ref' => $tenant->slug,
            'description' => "Superuser memperbarui mitra {$tenant->name}: status={$validated['status']}, paket={$validated['plan']}, kuota_cabang={$maxBranches}"
                .(! empty($validated['extend_days']) ? ", tambah={$validated['extend_days']}hr" : '')
                .(! empty($validated['bonus_wa_tokens']) ? ", bonus_wa={$validated['bonus_wa_tokens']}" : '')
                .(! empty($validated['reset_owner_pin']) ? ', reset_pin_owner=YA' : ''),
        ]);

        return response()->json([
            'message' => "Tenant {$tenant->name} berhasil diperbarui oleh Superuser!",
            'tenant' => $tenant->fresh(),
        ]);
    }

    public function inspectTenant(Request $request, Tenant $tenant)
    {
        $this->guardSuperuser($request);

        $branches = Branch::where('tenant_id', $tenant->id)->orderByDesc('is_main')->orderBy('id')->get();
        $branchMap = $branches->keyBy('id');

        $users = User::where('tenant_id', $tenant->id)
            ->orderByDesc('is_active')
            ->orderBy('role')
            ->orderBy('name')
            ->get()
            ->map(function (User $u) use ($branchMap) {
                $arr = $u->toArray();
                $arr['branch_name'] = $branchMap->get($u->branch_id)?->name ?? 'Semua / Pusat';

                return $arr;
            });

        $totalOrders = Order::where('tenant_id', $tenant->id)->where('process_status', '!=', 'voided')->count();
        $paidRevenue = (int) Order::where('tenant_id', $tenant->id)
            ->where('payment_status', 'paid')
            ->where('process_status', '!=', 'voided')
            ->sum('total_amount');
        $openComplaints = OrderComplaint::where('tenant_id', $tenant->id)
            ->whereIn('status', ['open', 'investigating'])
            ->count();
        $overdueOrders = Order::where('tenant_id', $tenant->id)
            ->whereNotIn('process_status', ['ready', 'completed', 'voided'])
            ->whereNotNull('due_at')
            ->where('due_at', '<', now())
            ->count();

        $daysRemaining = $tenant->subscription_ends_at
            ? max(0, (int) now()->diffInDays($tenant->subscription_ends_at, false))
            : 0;

        return response()->json([
            'tenant' => array_merge($tenant->toArray(), [
                'days_remaining' => $daysRemaining,
                'has_owner_pin' => ! empty($tenant->owner_pin_hash),
            ]),
            'branches' => $branches,
            'users' => $users,
            'metrics' => [
                'total_orders' => $totalOrders,
                'paid_revenue' => $paidRevenue,
                'open_complaints' => $openComplaints,
                'overdue_orders' => $overdueOrders,
                'customers_count' => Customer::where('tenant_id', $tenant->id)->count(),
                'packages_count' => ServicePackage::where('tenant_id', $tenant->id)->where('is_active', true)->count(),
                'active_staff' => User::where('tenant_id', $tenant->id)->where('is_active', true)->count(),
            ],
            'recent_orders' => Order::with(['customer', 'branch'])->where('tenant_id', $tenant->id)->latest()->limit(15)->get(),
            'recent_complaints' => OrderComplaint::with('order')->where('tenant_id', $tenant->id)->latest()->limit(10)->get(),
            'recent_audit_logs' => AuditLog::where('tenant_id', $tenant->id)->latest()->limit(20)->get(),
            'invoices' => SubscriptionInvoice::where('tenant_id', $tenant->id)->latest()->limit(15)->get(),
        ]);
    }

    public function updateUser(Request $request, User $user)
    {
        $this->guardSuperuser($request);
        abort_if($user->isSuperuser(), 422, 'Akun Superuser tidak dapat diubah melalui form perbaikan mitra.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:120', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', 'in:owner,admin_branch,cashier,production,courier'],
            'branch_id' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
            'new_password' => ['nullable', 'string', 'min:6'],
        ]);

        if (! empty($validated['branch_id'])) {
            Branch::where('tenant_id', $user->tenant_id)->findOrFail($validated['branch_id']);
        }

        $updates = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? $user->phone,
            'role' => $validated['role'],
            'branch_id' => $validated['branch_id'] ?? $user->branch_id,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $user->is_active,
        ];

        $passwordReset = false;
        if (! empty($validated['new_password'])) {
            $updates['password'] = $validated['new_password'];
            $passwordReset = true;
        }

        $user->update($updates);

        AuditLog::create([
            'tenant_id' => $user->tenant_id,
            'actor_user_id' => $request->user()->id,
            'actor_name' => $request->user()->name.' (Superuser)',
            'action' => 'SUPERUSER_USER_REPAIRED',
            'severity' => 'warning',
            'target_ref' => $user->email,
            'description' => "Superuser memperbaiki akun {$user->name} (role={$validated['role']}, aktif=".($updates['is_active'] ? 'YA' : 'TIDAK').')'
                .($passwordReset ? ' beserta reset kata sandi.' : '.'),
        ]);

        return response()->json([
            'message' => "Akun {$user->name} berhasil diperbarui!",
            'user' => $user->fresh(),
        ]);
    }

    public function markInvoicePaid(Request $request, SubscriptionInvoice $invoice)
    {
        $this->guardSuperuser($request);

        $invoice->markAsPaid();

        AuditLog::create([
            'tenant_id' => $invoice->tenant_id,
            'actor_user_id' => $request->user()->id,
            'actor_name' => $request->user()->name.' (Superuser)',
            'action' => 'SUPERUSER_INVOICE_PAID',
            'severity' => 'info',
            'target_ref' => $invoice->invoice_number,
            'description' => "Superuser menandai tagihan {$invoice->invoice_number} senilai Rp ".number_format($invoice->amount, 0, ',', '.').' sebagai LUNAS manual.',
        ]);

        return response()->json([
            'message' => "Tagihan {$invoice->invoice_number} ditandai LUNAS & paket mitra aktif!",
            'invoice' => $invoice->fresh('tenant'),
        ]);
    }

    public function impersonateUser(Request $request, User $user)
    {
        $this->guardSuperuser($request);
        abort_if($user->isSuperuser() || ! $user->tenant_id, 422, 'Hanya akun mitra UMKM yang dapat diakses dengan Mode Support.');

        $superuser = $request->user();

        AuditLog::create([
            'tenant_id' => $user->tenant_id,
            'actor_user_id' => $superuser->id,
            'actor_name' => $superuser->name.' (Superuser)',
            'action' => 'SUPERUSER_IMPERSONATE_START',
            'severity' => 'warning',
            'target_ref' => $user->email,
            'description' => "Superuser {$superuser->name} masuk ke Mode Support sebagai {$user->name} ({$user->role}).",
        ]);

        Auth::login($user);
        $request->session()->put('impersonator_superuser_id', $superuser->id);
        $request->session()->put('impersonator_superuser_name', $superuser->name);

        return response()->json([
            'message' => "Masuk ke Mode Support sebagai {$user->name}!",
        ]);
    }

    public function storeAnnouncement(Request $request)
    {
        $this->guardSuperuser($request);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'message' => ['required', 'string', 'max:500'],
            'level' => ['required', 'in:info,promo,warning'],
        ]);

        $announcement = Announcement::create(array_merge($validated, [
            'is_active' => true,
            'created_by' => $request->user()->id,
        ]));

        return response()->json(['message' => 'Pengumuman berhasil disiarkan ke seluruh Desktop UMKM!', 'announcement' => $announcement], 201);
    }

    public function updateAnnouncement(Request $request, Announcement $announcement)
    {
        $this->guardSuperuser($request);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'message' => ['required', 'string', 'max:500'],
            'level' => ['required', 'in:info,promo,warning'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $announcement->update([
            'title' => $validated['title'],
            'message' => $validated['message'],
            'level' => $validated['level'],
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $announcement->is_active,
        ]);

        return response()->json(['message' => 'Pengumuman berhasil diperbarui!', 'announcement' => $announcement->fresh()]);
    }

    public function deleteAnnouncement(Request $request, Announcement $announcement)
    {
        $this->guardSuperuser($request);
        $announcement->delete();

        return response()->json(['message' => 'Pengumuman berhasil dihapus!']);
    }

    public function storeGuide(Request $request)
    {
        $this->guardSuperuser($request);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', 'max:30'],
            'window_key' => ['nullable', 'string', 'max:40'],
            'summary' => ['required', 'string', 'max:255'],
            'steps' => ['required', 'array', 'min:1'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $guide = Guide::create([
            'slug' => Str::slug($validated['title']).'-'.Str::lower(Str::random(4)),
            'title' => $validated['title'],
            'category' => $validated['category'],
            'window_key' => $validated['window_key'] ?? null,
            'summary' => $validated['summary'],
            'steps_json' => $validated['steps'],
            'sort_order' => (int) ($validated['sort_order'] ?? (Guide::count() + 1)),
            'is_published' => true,
        ]);

        return response()->json(['message' => 'Artikel panduan baru berhasil diterbitkan!', 'guide' => $guide], 201);
    }

    public function updateGuide(Request $request, Guide $guide)
    {
        $this->guardSuperuser($request);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', 'max:30'],
            'window_key' => ['nullable', 'string', 'max:40'],
            'summary' => ['required', 'string', 'max:255'],
            'steps' => ['required', 'array', 'min:1'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_published' => ['nullable', 'boolean'],
        ]);

        $guide->update([
            'title' => $validated['title'],
            'category' => $validated['category'],
            'window_key' => $validated['window_key'] ?? null,
            'summary' => $validated['summary'],
            'steps_json' => $validated['steps'],
            'sort_order' => (int) ($validated['sort_order'] ?? $guide->sort_order),
            'is_published' => array_key_exists('is_published', $validated) ? (bool) $validated['is_published'] : $guide->is_published,
        ]);

        return response()->json(['message' => 'Artikel panduan berhasil diperbarui!', 'guide' => $guide->fresh()]);
    }

    public function deleteGuide(Request $request, Guide $guide)
    {
        $this->guardSuperuser($request);
        $guide->delete();

        return response()->json(['message' => 'Artikel panduan berhasil dihapus!']);
    }
}
