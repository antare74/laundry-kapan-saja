<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ExpenseController extends Controller
{
    public function storeExpense(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $request->user()->tenant_id)],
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
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $request->user()->tenant_id)],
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
}
