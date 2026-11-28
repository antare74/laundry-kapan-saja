<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class SubscriptionInvoice extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Tandai lunas & aktifkan paket/kuota tenant. Idempoten: callback gateway boleh datang berulang.
     */
    public function markAsPaid(): void
    {
        DB::transaction(function () {
            $invoice = static::withoutGlobalScopes()->lockForUpdate()->findOrFail($this->id);
            if ($invoice->status === 'paid') {
                return;
            }

            $invoice->update(['status' => 'paid', 'paid_at' => now()]);

            $tenant = Tenant::findOrFail($invoice->tenant_id);
            $baseDate = ($tenant->subscription_ends_at && $tenant->subscription_ends_at->isFuture())
                ? $tenant->subscription_ends_at
                : now();

            $updates = ['status' => 'active'];
            if ($invoice->months_added > 0) {
                $updates['subscription_ends_at'] = $baseDate->copy()->addDays(30 * $invoice->months_added);
            }

            if ($invoice->type === 'juragan_500k') {
                $updates['plan'] = 'juragan_500k';
                $updates['max_branches'] = 15;
            } elseif (in_array($invoice->type, ['umkm_100k', 'yearly_1000k'], true)) {
                // Bayar harga UMKM = kuota UMKM (mencegah Juragan memperpanjang dengan harga Rp 100rb).
                $updates['plan'] = 'umkm_100k';
                $updates['max_branches'] = 3;
            }

            $tenant->update($updates);
            if ($invoice->wa_tokens_added > 0) {
                $tenant->increment('wa_token_balance', $invoice->wa_tokens_added);
            }

            $this->setRawAttributes($invoice->getAttributes(), true);
        });
    }
}
