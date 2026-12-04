<?php

namespace App\Http\Controllers;

use App\Models\Tenant;

abstract class Controller
{
    protected function ensureTenantWritable(Tenant $tenant): void
    {
        if ($tenant->status === 'suspended') {
            abort(402, 'Masa aktif langganan toko Anda telah habis. Silakan perpanjang paket di jendela Langganan untuk kembali mencatat transaksi.');
        }
    }
}
