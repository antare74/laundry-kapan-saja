<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model
{
    protected $guarded = ['id'];

    protected $hidden = [
        'owner_pin_hash',
        'payment_api_key',
    ];

    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime',
            'subscription_ends_at' => 'datetime',
            'parfum_options_json' => 'array',
        ];
    }

    public function parfumOptions(): array
    {
        $list = array_values(array_filter(array_map(
            static fn ($item) => trim((string) $item),
            is_array($this->parfum_options_json) ? $this->parfum_options_json : []
        )));

        if ($list === []) {
            return ['Sakura Fresh', 'Sakura Lembut', 'Akasia Strong', 'Downy Mistik', 'Tanpa Parfum'];
        }

        return $list;
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(SubscriptionInvoice::class);
    }

    /**
     * Masih di bulan gratis pertama & belum pernah membayar.
     */
    public function isOnTrial(): bool
    {
        return (bool) $this->trial_ends_at?->isFuture()
            && ! $this->invoices()->withoutGlobalScopes()->where('status', 'paid')->exists();
    }

    /**
     * Sisa hari tenggang (H+3 setelah masa aktif habis) sebelum scheduler mengunci toko (suspended).
     */
    public function graceDaysLeft(): int
    {
        if (! $this->subscription_ends_at || $this->subscription_ends_at->isFuture()) {
            return 0;
        }

        return max(0, (int) ceil(now()->diffInDays($this->subscription_ends_at->copy()->addDays(3), false)));
    }

    public function effectiveEndDate()
    {
        if ($this->subscription_ends_at && $this->subscription_ends_at->isFuture()) {
            return $this->subscription_ends_at;
        }

        return $this->trial_ends_at ?? $this->subscription_ends_at;
    }
}
