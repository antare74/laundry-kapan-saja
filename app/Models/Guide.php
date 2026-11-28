<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Guide extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'steps_json' => 'array',
            'is_published' => 'boolean',
        ];
    }
}
