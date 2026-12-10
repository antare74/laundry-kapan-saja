<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Order;
use App\Models\ServicePackage;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class PublicController extends Controller
{
    public function landing()
    {
        return view('landing');
    }

    /**
     * Sitemap XML: beranda, demo, dan landing tenant yang aktif.
     */
    public function sitemap(): Response
    {
        $urls = [route('landing'), route('demo')];

        Tenant::where('landing_enabled', true)
            ->where('status', '!=', 'suspended')
            ->orderBy('id')
            ->pluck('slug')
            ->each(function (string $slug) use (&$urls): void {
                $urls[] = route('tenant.landing', $slug);
            });

        return response()->view('sitemap', ['urls' => $urls])->header('Content-Type', 'application/xml');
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
     * Halaman Landing Page Publik Khusus Masing-Masing Laundry
     */
    public function tenantLanding(string $slug)
    {
        $tenant = Tenant::where('slug', $slug)->firstOrFail();

        if (! $tenant->landing_enabled || $tenant->status === 'suspended') {
            abort(404);
        }

        $branches = Branch::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->get();

        $packages = ServicePackage::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->orderBy('category')
            ->orderBy('price')
            ->get();

        $categoryLabels = [
            'kiloan' => 'Laundry Kiloan',
            'satuan' => 'Cuci Satuan',
            'express' => 'Layanan Express',
            'karpet' => 'Karpet & Bedcover',
            'sepatu' => 'Sepatu & Tas',
        ];

        $packagesByCategory = $packages->groupBy(fn (ServicePackage $pkg) => strtolower((string) ($pkg->category ?: 'lainnya')))
            ->map(fn ($items, $key) => [
                'key' => $key,
                'label' => $categoryLabels[$key] ?? ucfirst((string) $key),
                'items' => $items,
            ]);

        $ratingRow = Order::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereNotNull('customer_rating')
            ->selectRaw('COUNT(*) as total_reviews, AVG(customer_rating) as avg_rating')
            ->first();

        $testimonials = Order::withoutGlobalScopes()
            ->with('customer:id,name')
            ->where('tenant_id', $tenant->id)
            ->where('customer_rating', '>=', 4)
            ->whereNotNull('customer_feedback')
            ->where('customer_feedback', '!=', '')
            ->latest('feedback_at')
            ->limit(6)
            ->get()
            ->map(function (Order $order) {
                $fullName = trim((string) ($order->customer?->name ?? 'Pelanggan'));
                $parts = preg_split('/\s+/', $fullName) ?: ['Pelanggan'];
                $shortName = $parts[0].(isset($parts[1]) ? ' '.mb_substr($parts[1], 0, 1).'.' : '');

                return [
                    'name' => $shortName,
                    'rating' => (int) $order->customer_rating,
                    'feedback' => trim((string) $order->customer_feedback),
                    'date' => optional($order->feedback_at ?? $order->created_at)->translatedFormat('d M Y'),
                ];
            });

        $mainBranch = $branches->first();
        $primaryPhone = $tenant->phone_wa ?: $mainBranch?->phone_wa;
        $waUrl = Tenant::formatWhatsappUrl(
            $primaryPhone,
            "Halo {$tenant->name}, saya ingin bertanya / pesan layanan laundry."
        );

        return view('tenant_landing', [
            'tenant' => $tenant,
            'branches' => $branches,
            'mainBranch' => $mainBranch,
            'packages' => $packages,
            'packagesByCategory' => $packagesByCategory,
            'parfums' => $tenant->parfumOptions(),
            'palette' => $tenant->accentPalette(),
            'landingConfig' => $tenant->landingConfig(),
            'testimonials' => $testimonials,
            'waUrl' => $waUrl,
            'ratingAvg' => $ratingRow && (int) $ratingRow->total_reviews > 0
                ? round((float) $ratingRow->avg_rating, 1)
                : null,
            'ratingCount' => $ratingRow ? (int) $ratingRow->total_reviews : 0,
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
                'photos' => fn ($q) => $q->withoutGlobalScopes(),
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
     * Gambar QRIS toko untuk dipindai pelanggan (publik: memang ditempel di kasir & nota).
     */
    public function branchQris(int $branchId, string $key)
    {
        $branch = Branch::withoutGlobalScopes()->findOrFail($branchId);
        abort_unless($branch->qris_static_path && hash_equals($branch->qrisAccessKey(), $key) && Storage::exists($branch->qris_static_path), 404);

        return Storage::response($branch->qris_static_path, null, [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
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
