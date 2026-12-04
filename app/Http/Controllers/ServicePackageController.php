<?php

namespace App\Http\Controllers;

use App\Models\OrderItem;
use App\Models\ServicePackage;
use Illuminate\Http\Request;

class ServicePackageController extends Controller
{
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
}
