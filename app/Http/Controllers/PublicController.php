<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Tenant;
use Illuminate\Http\Request;

class PublicController extends Controller
{
    public function landing()
    {
        return view('landing');
    }

    /**
     * Mode Demo Publik Tanpa Login:
     * 0% menyentuh SQLite/MySQL (murni merender shell statis yang berjalan dengan IndexedDB browser pengunjung).
     */
    public function demo()
    {
        return view('workspace', [
            'mode' => 'demo',
        ]);
    }

    public function app(Request $request)
    {
        return view('workspace', [
            'mode' => 'auth',
        ]);
    }

    /**
     * Halaman Nota Digital & Live Tracking Pelanggan (Tanpa Login, Tanpa Install Aplikasi)
     */
    public function publicTracking(string $token)
    {
        $order = Order::withoutGlobalScopes()
            ->with([
                'items',
                'customer' => fn ($q) => $q->withoutGlobalScopes(),
                'branch' => fn ($q) => $q->withoutGlobalScopes(),
                'processLogs' => fn ($q) => $q->withoutGlobalScopes()->orderBy('completed_at'),
            ])
            ->where('public_tracking_token', $token)
            ->firstOrFail();

        $tenant = Tenant::find($order->tenant_id);

        return view('public_receipt', [
            'order' => $order,
            'tenant' => $tenant,
        ]);
    }

    /**
     * Kanal Komplain Privat di Nota Digital (Mencegah Bintang 1 di Google Maps)
     */
    public function submitPublicFeedback(Request $request, string $token)
    {
        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'complaint_text' => ['nullable', 'string', 'max:500'],
        ]);

        $order = Order::withoutGlobalScopes()
            ->where('public_tracking_token', $token)
            ->firstOrFail();

        $order->update([
            'customer_rating' => $validated['rating'],
            'customer_complaint_text' => $validated['complaint_text'] ?? null,
        ]);

        if ($validated['rating'] <= 3 || ! empty($validated['complaint_text'])) {
            AuditLog::withoutGlobalScopes()->create([
                'tenant_id' => $order->tenant_id,
                'branch_id' => $order->branch_id,
                'actor_name' => 'Pelanggan Nota Digital',
                'action' => 'CUSTOMER_COMPLAINT_ALERT',
                'severity' => 'critical',
                'target_ref' => $order->invoice_code,
                'description' => "Rating {$validated['rating']}/5 dari pelanggan: ".($validated['complaint_text'] ?: 'Tanpa pesan'),
            ]);
        }

        return back()->with('status', 'Terima kasih! Masukan Anda langsung diterima oleh Owner toko untuk ditindaklanjuti.');
    }
}
