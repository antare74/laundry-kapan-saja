<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class BillingController extends Controller
{
    /**
     * Auto-Payment Tagihan Langganan SaaS (100rb / 500rb / Tahunan / Token WA)
     */
    public function createSubscriptionInvoice(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isOwner(), 403);
        abort_unless(
            config('services.duitku.enabled'),
            503,
            'Pembayaran online belum tersedia. Bulan pertama gratis, hubungi kami di '.config('app.support_email').' untuk perpanjangan.'
        );

        $validated = $request->validate([
            'package_code' => ['required', 'in:umkm_100k,juragan_500k,yearly_1000k,wa_topup_100'],
            'payment_method' => ['nullable', 'in:qris,va_bca,ewallet'],
        ]);

        $catalog = [
            'umkm_100k' => ['amount' => 100000, 'months' => 1, 'tokens' => 0, 'label' => 'Paket UMKM 1 Bulan'],
            'juragan_500k' => ['amount' => 500000, 'months' => 1, 'tokens' => 100, 'label' => 'Paket Juragan 1 Bulan'],
            'yearly_1000k' => ['amount' => 1000000, 'months' => 12, 'tokens' => 100, 'label' => 'Paket UMKM 12 Bulan'],
            'wa_topup_100' => ['amount' => 50000, 'months' => 0, 'tokens' => 100, 'label' => 'Top Up 100 Token WA'],
        ];

        if (in_array($validated['package_code'], ['umkm_100k', 'yearly_1000k'], true)) {
            $branchCount = Branch::count();
            abort_if($branchCount > 3, 422, "Toko Anda memiliki {$branchCount} cabang. Perpanjang dengan Paket Juragan agar semua cabang tetap aktif.");
        }

        // Link bayar Duitku berlaku 60 menit (expiryPeriod): tagihan lama ditandai kedaluwarsa,
        // dan tagihan paket yang sama yang masih berlaku dipakai ulang agar tidak menumpuk.
        SubscriptionInvoice::where('status', 'pending')
            ->whereNotNull('payment_url')
            ->where('created_at', '<', now()->subMinutes(60))
            ->update(['status' => 'expired']);

        $reusable = SubscriptionInvoice::where('status', 'pending')
            ->where('type', $validated['package_code'])
            ->whereNotNull('payment_url')
            ->where('created_at', '>=', now()->subMinutes(50))
            ->latest('id')
            ->first();

        if ($reusable) {
            return response()->json([
                'message' => 'Melanjutkan tagihan yang sudah dibuat. Mengarahkan ke halaman pembayaran Duitku...',
                'invoice' => $reusable,
            ]);
        }

        $chosen = $catalog[$validated['package_code']];
        $invoiceNumber = 'SUB-'.now()->format('Ym').'-'.strtoupper(Str::random(8));
        $paymentReference = 'PG-SIM-'.strtoupper(Str::random(8));
        $paymentUrl = null;

        if (config('services.duitku.merchant_code')) {
            $duitku = $this->createDuitkuInvoice($user, $invoiceNumber, $chosen['label'], $chosen['amount']);
            abort_unless($duitku, 502, 'Gagal membuat tagihan di Duitku. Silakan coba lagi beberapa saat.');
            [$paymentReference, $paymentUrl] = $duitku;
        }

        $inv = SubscriptionInvoice::create([
            'tenant_id' => $user->tenant_id,
            'invoice_number' => $invoiceNumber,
            'type' => $validated['package_code'],
            'amount' => $chosen['amount'],
            'months_added' => $chosen['months'],
            'wa_tokens_added' => $chosen['tokens'],
            'payment_method' => $validated['payment_method'] ?? 'qris',
            'payment_reference' => $paymentReference,
            'payment_url' => $paymentUrl,
            'status' => 'pending',
        ]);

        return response()->json([
            'message' => $paymentUrl ? 'Tagihan dibuat! Mengarahkan ke halaman pembayaran Duitku...' : 'Tagihan simulasi berhasil dibuat!',
            'invoice' => $inv,
        ], 201);
    }

    /**
     * Duitku POP Create Invoice (https://docs.duitku.com/pop/id/). Pelanggan memilih metode bayar di halaman Duitku.
     *
     * @return array{0: string, 1: string}|null [reference, paymentUrl]
     */
    private function createDuitkuInvoice(User $user, string $invoiceNumber, string $packageLabel, int $amount): ?array
    {
        $merchantCode = config('services.duitku.merchant_code');
        $timestamp = (string) round(microtime(true) * 1000);
        $host = config('services.duitku.sandbox') ? 'https://api-sandbox.duitku.com' : 'https://api-prod.duitku.com';
        $productDetails = 'KapanSaja Laundry - '.$packageLabel;

        $response = Http::timeout(20)
            ->withHeaders([
                'x-duitku-timestamp' => $timestamp,
                'x-duitku-merchantcode' => $merchantCode,
                'x-duitku-signature' => hash_hmac('sha256', $merchantCode.$timestamp, config('services.duitku.api_key')),
            ])
            ->post("{$host}/api/merchant/createInvoice", [
                'paymentAmount' => $amount,
                'merchantOrderId' => $invoiceNumber,
                'productDetails' => $productDetails,
                'email' => $user->email,
                'phoneNumber' => (string) $user->phone,
                'customerVaName' => Str::limit($user->name, 20, ''),
                'merchantUserInfo' => $user->email,
                'itemDetails' => [['name' => Str::limit($productDetails, 50, ''), 'price' => $amount, 'quantity' => 1]],
                'callbackUrl' => route('payments.duitku.callback'),
                'returnUrl' => route('workspace'),
                'expiryPeriod' => 60,
            ]);

        if (! $response->successful() || ! $response->json('paymentUrl')) {
            report(new \RuntimeException("Duitku createInvoice gagal [{$response->status()}]: {$response->body()}"));

            return null;
        }

        return [$response->json('reference'), $response->json('paymentUrl')];
    }

    /**
     * Belum ada webhook payment gateway: hanya Superuser yang boleh memverifikasi pembayaran.
     * Owner hanya boleh "Simulasi Bayar" di environment local/testing.
     */
    public function confirmSubscriptionPayment(Request $request, SubscriptionInvoice $invoice)
    {
        $user = $request->user();
        abort_unless(
            $user->isSuperuser() || ($user->isOwner() && app()->environment('local', 'testing') && in_array($request->ip(), ['127.0.0.1', '::1'], true)),
            403,
            'Pembayaran hanya dapat diverifikasi oleh Superuser Platform.'
        );

        $invoice->markAsPaid();

        return response()->json(['message' => 'Pembayaran terverifikasi otomatis! Paket & kuota cabang telah aktif.']);
    }
}
