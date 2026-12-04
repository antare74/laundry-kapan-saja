<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Expense;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;

class BranchController extends Controller
{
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
}
