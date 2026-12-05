<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Branch extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected $hidden = ['qris_static_path'];

    protected $appends = ['qris_url'];

    protected function casts(): array
    {
        return [
            'is_main' => 'boolean',
            'is_active' => 'boolean',
            'free_delivery_min_kg' => 'float',
        ];
    }

    /**
     * Gambar QRIS statis milik toko (uang langsung masuk ke rekening pemilik, bukan platform).
     * ?v= berganti tiap QRIS diganti agar cache browser tidak menampilkan QRIS lama.
     */
    protected function qrisUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->qris_static_path
            ? route('branch.qris', ['branchId' => $this->id, 'v' => substr(md5($this->qris_static_path), 0, 8)])
            : null);
    }

    public function hasStorePaymentInfo(): bool
    {
        return (bool) ($this->qris_static_path || $this->bank_account_number);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
