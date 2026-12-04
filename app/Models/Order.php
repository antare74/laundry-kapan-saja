<?php

namespace App\Models;

use App\Jobs\SendOrderWhatsappNotification;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::created(fn (Order $order) => $order->notifyCustomerViaWhatsapp('created'));

        static::updated(function (Order $order) {
            if ($order->wasChanged('process_status') && $order->process_status === 'ready') {
                $order->notifyCustomerViaWhatsapp('ready');
            }
            if ($order->wasChanged('payment_status') && $order->payment_status === 'paid') {
                $order->notifyCustomerViaWhatsapp('paid');
            }
        });
    }

    /**
     * @param  'created'|'ready'|'paid'  $event
     */
    public function notifyCustomerViaWhatsapp(string $event): void
    {
        if (config('services.fonnte.token')) {
            SendOrderWhatsappNotification::dispatch($this->id, $event);
        }
    }

    protected function casts(): array
    {
        return [
            'total_weight_kg' => 'float',
            'paid_at' => 'datetime',
            'due_at' => 'datetime',
            'picked_up_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(OrderPhoto::class);
    }

    public function processLogs(): HasMany
    {
        return $this->hasMany(OrderProcessLog::class);
    }

    public function delivery(): HasOne
    {
        return $this->hasOne(Delivery::class);
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(OrderComplaint::class);
    }
}
