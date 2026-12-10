<?php

namespace App\Http\Controllers;

use App\Models\CashierShift;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DeliveryController extends Controller
{
    public function storePickupTask(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $request->user()->tenant_id)],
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
}
