<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

class Customer extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_b2b' => 'boolean',
            'deposit_balance_kg' => 'float',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function depositTransactions(): HasMany
    {
        return $this->hasMany(DepositTransaction::class);
    }

    /**
     * Satu-satunya jalur untuk mengubah saldo deposit Rupiah: kunci baris, ubah saldo, catat riwayat.
     * Wajib dipanggil di dalam DB::transaction agar lock berlaku sampai commit.
     *
     * @param  int  $amountRp  Positif untuk isi saldo, negatif untuk potong saldo.
     * @param  array{branch_id?: int|null, order_id?: int|null, payment_method?: string|null, notes?: string|null}  $attributes
     */
    public function adjustDeposit(int $amountRp, string $type, array $attributes = []): DepositTransaction
    {
        $locked = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
        $balanceAfter = (int) $locked->deposit_balance_rp + $amountRp;

        abort_if($balanceAfter < 0, 422, 'Saldo Deposit Rupiah pelanggan tidak mencukupi.');

        $locked->update(['deposit_balance_rp' => $balanceAfter]);
        $this->deposit_balance_rp = $balanceAfter;

        return $this->depositTransactions()->create([
            'tenant_id' => $this->tenant_id,
            'actor_user_id' => Auth::id(),
            'type' => $type,
            'amount_rp' => $amountRp,
            'balance_after_rp' => $balanceAfter,
            ...$attributes,
        ]);
    }
}
