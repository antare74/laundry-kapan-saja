<?php

namespace App\Http\Controllers;

use App\Models\SubscriptionInvoice;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DuitkuCallbackController extends Controller
{
    /**
     * Callback HTTP Duitku POP (x-www-form-urlencoded). Satu-satunya jalur yang boleh menandai tagihan lunas di produksi.
     * Duitku mengirim ulang (maks 5x) selama belum menerima HTTP 200.
     */
    public function __invoke(Request $request): Response
    {
        abort_unless(config('services.duitku.enabled'), 503, 'Pembayaran online dinonaktifkan');

        $validated = $request->validate([
            'merchantCode' => ['required', 'string'],
            'amount' => ['required', 'string'],
            'merchantOrderId' => ['required', 'string'],
            'signature' => ['required', 'string'],
            'resultCode' => ['nullable', 'string'],
            'reference' => ['nullable', 'string'],
            'paymentCode' => ['nullable', 'string'],
        ]);

        $merchantCode = (string) config('services.duitku.merchant_code');
        $expectedSignature = hash_hmac(
            'sha256',
            $validated['merchantCode'].$validated['amount'].$validated['merchantOrderId'],
            (string) config('services.duitku.api_key'),
        );

        abort_unless(
            $merchantCode !== ''
                && hash_equals($merchantCode, $validated['merchantCode'])
                && hash_equals($expectedSignature, $validated['signature']),
            403,
            'Bad Signature'
        );

        $invoice = SubscriptionInvoice::withoutGlobalScopes()
            ->where('invoice_number', $validated['merchantOrderId'])
            ->firstOrFail();

        abort_unless((int) round((float) $validated['amount']) === (int) $invoice->amount, 422, 'Amount mismatch');

        if (($validated['resultCode'] ?? null) === '00') {
            $invoice->forceFill(array_filter([
                'payment_reference' => $validated['reference'] ?? null,
                'payment_method' => isset($validated['paymentCode']) ? 'duitku_'.$validated['paymentCode'] : null,
            ]))->save();
            $invoice->markAsPaid();
        } elseif ($invoice->status === 'pending') {
            $invoice->update(['status' => 'failed']);
        }

        return response('OK');
    }
}
