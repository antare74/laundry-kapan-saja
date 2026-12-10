<?php

use App\Models\OrderPhoto;
use App\Models\Tenant;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Cronjob khusus Shared Hosting (cukup 1 baris cPanel schedule:run setiap menit!)
Artisan::command('saas:housekeeping', function () {
    // 1. Cek masa aktif Trial / Subscription -> pindah ke grace_period (H+3) lalu suspended
    Tenant::where('status', 'active')
        ->whereNotNull('subscription_ends_at')
        ->where('subscription_ends_at', '<', now())
        ->update(['status' => 'grace_period']);

    Tenant::where('status', 'grace_period')
        ->whereNotNull('subscription_ends_at')
        ->where('subscription_ends_at', '<', now()->subDays(3))
        ->update(['status' => 'suspended']);

    // 2. Bersihkan foto operasional lokal > 45 hari (di AWS S3 dibantu S3 Lifecycle Rule otomatis)
    $expiredPhotos = OrderPhoto::withoutGlobalScopes()
        ->whereNotNull('expires_at')
        ->where('expires_at', '<', now())
        ->limit(100)
        ->get();

    foreach ($expiredPhotos as $photo) {
        if ($photo->storage_disk === 'public' && Storage::disk('public')->exists($photo->file_path)) {
            Storage::disk('public')->delete($photo->file_path);
        }
        $photo->delete();
    }

    $this->info('Housekeeping selesai dijalankan.');
})->purpose('Cek masa langganan UMKM & hapus foto operasional > 45 hari');

Schedule::command('saas:housekeeping')->hourly();
Schedule::command('queue:work --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping();

// Penanda bahwa cron schedule:run berjalan; dibaca lewat Cache::get('scheduler:heartbeat').
Schedule::call(fn () => Cache::forever('scheduler:heartbeat', now()->toIso8601String()))->everyMinute()->name('scheduler-heartbeat');
