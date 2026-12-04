<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\DepositTransaction;
use App\Models\Expense;
use App\Models\Order;
use App\Models\Payroll;
use Illuminate\Http\Request;

class ReportController extends Controller
{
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
            ->get();

        $expenses = Expense::when($branchFilter, fn ($q) => $q->where('branch_id', $branchFilter))
            ->whereBetween('expense_date', [$dateFrom, $dateTo])
            ->latest('expense_date')
            ->latest('id')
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
}
