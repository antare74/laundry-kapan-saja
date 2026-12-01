<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class OrderPhoto extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected $appends = ['url'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }

    /**
     * Bucket S3 bersifat privat, jadi fotonya dibuka lewat link bertanda tangan yang berlaku sebentar.
     */
    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => $this->storage_disk === 's3'
            ? Storage::disk('s3')->temporaryUrl($this->file_path, now()->addHour())
            : Storage::disk($this->storage_disk)->url($this->file_path));
    }
}
