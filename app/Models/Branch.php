<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Branch extends Model
{
    public const DEFAULT_ADDRESS = 'Alamat Utama Outlet';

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
     * Kunci di URL berganti tiap QRIS diganti (cache browser tidak menampilkan QRIS lama)
     * dan tidak bisa ditebak, jadi QRIS cabang lain tidak bisa dipanen dengan menebak ID.
     */
    protected function qrisUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->qris_static_path
            ? route('branch.qris', ['branchId' => $this->id, 'key' => $this->qrisAccessKey()])
            : null);
    }

    public function qrisAccessKey(): string
    {
        return substr(hash_hmac('sha256', 'qris:'.$this->id.':'.$this->qris_static_path, (string) config('app.key')), 0, 20);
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

    /**
     * Alamat untuk ditampilkan ke publik; null bila masih alamat bawaan pendaftaran.
     */
    public function publicAddress(): ?string
    {
        $address = trim((string) $this->address);

        return $address === '' || $address === self::DEFAULT_ADDRESS ? null : $address;
    }
}
