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
            'landing_config_json' => 'array',
            'landing_enabled' => 'boolean',
            'wa_auto_notify' => 'boolean',
        ];
    }

    /**
     * Format Indonesian phone number into a clickable WhatsApp chat URL.
     */
    public static function formatWhatsappUrl(?string $phone, ?string $message = null): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '' || $digits === null) {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        // api.whatsapp.com langsung, bukan redirect wa.me yang kadang merusak emoji jadi "�".
        $url = "https://api.whatsapp.com/send?phone={$digits}";
        if ($message !== null && $message !== '') {
            $url .= '&text='.rawurlencode($message);
        }

        return $url;
    }

    /**
     * Accent color palette classes for the tenant's public landing page.
     *
     * @return array<string, string>
     */
    public function accentPalette(): array
    {
        $palettes = [
            'blue' => [
                'badge' => 'bg-blue-50 text-blue-700 border-blue-200',
                'button' => 'bg-blue-700 hover:bg-blue-800 text-white shadow-blue-700/25',
                'soft_bg' => 'bg-blue-50',
                'text' => 'text-blue-700',
                'border' => 'border-blue-200',
                'gradient' => 'from-blue-700 to-cyan-600',
                'avatar' => 'bg-blue-700 text-white',
            ],
            'emerald' => [
                'badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                'button' => 'bg-emerald-700 hover:bg-emerald-800 text-white shadow-emerald-700/25',
                'soft_bg' => 'bg-emerald-50',
                'text' => 'text-emerald-700',
                'border' => 'border-emerald-200',
                'gradient' => 'from-emerald-700 to-teal-600',
                'avatar' => 'bg-emerald-700 text-white',
            ],
            'violet' => [
                'badge' => 'bg-violet-50 text-violet-700 border-violet-200',
                'button' => 'bg-violet-700 hover:bg-violet-800 text-white shadow-violet-700/25',
                'soft_bg' => 'bg-violet-50',
                'text' => 'text-violet-700',
                'border' => 'border-violet-200',
                'gradient' => 'from-violet-700 to-indigo-600',
                'avatar' => 'bg-violet-700 text-white',
            ],
            'amber' => [
                'badge' => 'bg-amber-50 text-amber-800 border-amber-200',
                'button' => 'bg-amber-600 hover:bg-amber-700 text-white shadow-amber-600/25',
                'soft_bg' => 'bg-amber-50',
                'text' => 'text-amber-700',
                'border' => 'border-amber-200',
                'gradient' => 'from-amber-600 to-orange-500',
                'avatar' => 'bg-amber-600 text-white',
            ],
            'rose' => [
                'badge' => 'bg-rose-50 text-rose-700 border-rose-200',
                'button' => 'bg-rose-600 hover:bg-rose-700 text-white shadow-rose-600/25',
                'soft_bg' => 'bg-rose-50',
                'text' => 'text-rose-700',
                'border' => 'border-rose-200',
                'gradient' => 'from-rose-600 to-pink-600',
                'avatar' => 'bg-rose-600 text-white',
            ],
            'slate' => [
                'badge' => 'bg-slate-100 text-slate-800 border-slate-300',
                'button' => 'bg-slate-900 hover:bg-slate-800 text-white shadow-slate-900/20',
                'soft_bg' => 'bg-slate-100',
                'text' => 'text-slate-800',
                'border' => 'border-slate-300',
                'gradient' => 'from-slate-900 to-slate-700',
                'avatar' => 'bg-slate-900 text-white',
            ],
        ];

        return $palettes[$this->accent_color ?? 'blue'] ?? $palettes['blue'];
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

    /**
     * Normalized customization settings for the tenant's public landing page.
     *
     * @return array<string, mixed>
     */
    public function landingConfig(): array
    {
        $raw = is_array($this->landing_config_json) ? $this->landing_config_json : [];
        $defaultHighlights = [
            'Cuci 1 Mesin 1 Pelanggan',
            'Setrika Uap Rapi & Higienis',
            'Antar-Jemput Tepat Waktu',
            'Garansi Cuci Ulang 100%',
        ];

        $highlights = array_values(array_filter(array_map(
            static fn ($item) => trim((string) $item),
            is_array($raw['highlights'] ?? null) ? $raw['highlights'] : []
        )));

        $layoutCandidate = (string) ($raw['layout_style'] ?? 'modern');
        $layout = in_array($layoutCandidate, ['modern', 'bold', 'warm'], true)
            ? $layoutCandidate
            : 'modern';

        return [
            'hero_badge' => trim((string) ($raw['hero_badge'] ?? '')),
            'promo_banner' => trim((string) ($raw['promo_banner'] ?? '')),
            'layout_style' => $layout,
            'highlights' => $highlights !== [] ? array_slice($highlights, 0, 6) : $defaultHighlights,
            'show_order_calculator' => array_key_exists('show_order_calculator', $raw) ? (bool) $raw['show_order_calculator'] : true,
            'show_testimonials' => array_key_exists('show_testimonials', $raw) ? (bool) $raw['show_testimonials'] : true,
        ];
    }

    /**
     * Halaman toko baru layak diindeks Google setelah ada paket layanan aktif
     * dan alamat cabang asli (bukan alamat bawaan).
     */
    public function hasLandingContent(): bool
    {
        $hasPackage = ServicePackage::withoutGlobalScopes()
            ->where('tenant_id', $this->id)
            ->where('is_active', true)
            ->exists();

        return $hasPackage && Branch::withoutGlobalScopes()
            ->where('tenant_id', $this->id)
            ->where('is_active', true)
            ->get()
            ->contains(fn (Branch $branch): bool => $branch->publicAddress() !== null);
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
