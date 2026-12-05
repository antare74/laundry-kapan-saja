<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use Illuminate\Support\Str;

abstract class Controller
{
    protected function ensureTenantWritable(Tenant $tenant): void
    {
        if ($tenant->status === 'suspended') {
            abort(402, 'Masa aktif langganan toko Anda telah habis. Silakan perpanjang paket di jendela Langganan untuk kembali mencatat transaksi.');
        }
    }

    /**
     * Gambar dari browser dikirim sebagai data URL; isinya diperiksa ulang di server (bukan percaya label MIME-nya).
     *
     * @return array{bytes: string, extension: string}|null
     */
    protected function decodeImageDataUrl(?string $dataUrl, string $invalidMessage): ?array
    {
        if (! $dataUrl) {
            return null;
        }

        $bytes = base64_decode((string) Str::after($dataUrl, ','), true);
        $extension = $bytes === false ? null : match ((new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes)) {
            'image/webp' => 'webp',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => null,
        };

        abort_unless($extension, 422, $invalidMessage);

        return ['bytes' => $bytes, 'extension' => $extension];
    }
}
