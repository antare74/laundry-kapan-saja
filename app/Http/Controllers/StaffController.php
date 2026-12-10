<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Delivery;
use App\Models\EmployeeLoan;
use App\Models\OrderProcessLog;
use App\Models\Payroll;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StaffController extends Controller
{
    public function storeStaff(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isOwner(), 403);

        $validated = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $request->user()->tenant_id)],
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
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $request->user()->tenant_id)],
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
}
