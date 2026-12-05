<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Kirim WA otomatis ke pelanggan lewat Fonnte. Tiap pesan terkirim memotong 1 token WA tenant.
 */
class SendOrderWhatsappNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    /**
     * @param  'created'|'ready'|'paid'  $event
     */
    public function __construct(public int $orderId, public string $event)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        $token = (string) config('services.fonnte.token');
        $order = Order::withoutGlobalScopes()->with(['customer', 'branch'])->find($this->orderId);
        $phone = $order?->customer?->phone_wa;

        if ($token === '' || ! $order || ! $phone || $order->process_status === 'voided') {
            return;
        }

        $tenant = Tenant::find($order->tenant_id);

        // Owner mematikan WA otomatis, atau saldo token habis = pesan tidak dikirim. Token dipotong atomik.
        if (! $tenant || ! $tenant->wa_auto_notify || Tenant::whereKey($tenant->id)->where('wa_token_balance', '>', 0)->decrement('wa_token_balance') === 0) {
            return;
        }

        try {
            Http::withHeaders(['Authorization' => $token])
                ->asForm()
                ->timeout(15)
                ->post('https://api.fonnte.com/send', [
                    'target' => $phone,
                    'message' => $this->buildMessage($order, $tenant),
                    'countryCode' => '62',
                ])
                ->throw();
        } catch (Throwable $e) {
            $tenant->increment('wa_token_balance');

            throw $e;
        }
    }

    private function buildMessage(Order $order, Tenant $tenant): string
    {
        $paidLabel = $order->payment_status === 'paid' ? 'LUNAS' : 'BELUM BAYAR';
        $total = 'Rp '.number_format((int) $order->total_amount, 0, ',', '.');
        $place = $tenant->name.($order->branch ? " ({$order->branch->name})" : '');

        $lines = match ($this->event) {
            'ready' => [
                "Halo Kak *{$order->customer->name}*, cucian Anda di *{$place}* sudah *SIAP DIAMBIL* ✅",
                '',
                "🧾 *No. Nota:* {$order->invoice_code}",
                $order->rack_location ? "📦 *Rak:* {$order->rack_location}" : null,
                "💰 *Total:* {$total} ({$paidLabel})",
            ],
            'paid' => [
                "Halo Kak *{$order->customer->name}*, pembayaran nota *{$order->invoice_code}* di *{$place}* sebesar *{$total}* sudah kami terima. Terima kasih 🙏",
            ],
            default => [
                "Halo Kak *{$order->customer->name}* 👋",
                "Terima kasih telah mencuci di *{$place}*.",
                '',
                "🧾 *No. Nota:* {$order->invoice_code}",
                $order->due_at ? '⏰ *Estimasi Selesai:* '.$order->due_at->translatedFormat('d M H:i') : null,
                "💰 *Total:* {$total} ({$paidLabel})",
            ],
        };

        $canPayOnline = $order->payment_status !== 'paid' && $order->branch?->hasStorePaymentInfo();

        $lines[] = '';
        $lines[] = ($canPayOnline ? '💳 Bayar via QRIS/transfer & pantau cucian: ' : '📍 Pantau status cucian: ')
            .url('/nota/'.$order->public_tracking_token);

        return implode("\n", array_filter($lines, fn (?string $line) => $line !== null));
    }
}
