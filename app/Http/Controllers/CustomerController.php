<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\Customer;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    public function storeCustomer(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $request->user()->tenant_id)],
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
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $request->user()->tenant_id)],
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
}
