<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder) {
            if (! Auth::check()) {
                return;
            }

            $user = Auth::user();
            if ($user->isSuperuser()) {
                return;
            }

            // Fail-closed: user tanpa tenant (mis. login Google belum onboarding) tidak boleh melihat data siapa pun.
            $builder->where($builder->getModel()->getTable().'.tenant_id', $user->tenant_id ?? 0);
        });

        static::creating(function ($model) {
            if (empty($model->tenant_id) && Auth::check()) {
                $user = Auth::user();
                if ($user && $user->tenant_id) {
                    $model->tenant_id = $user->tenant_id;
                }
            }
        });
    }
}
