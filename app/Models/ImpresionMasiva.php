<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ImpresionMasiva extends Model
{
    protected $table = 'impresiones_masivas';

    protected $fillable = [
        'uuid', 'user_id', 'desde', 'hasta', 'tipos', 'estado', 'ruta_archivo', 'error',
    ];

    protected $casts = [
        'desde' => 'date',
        'hasta' => 'date',
        'tipos' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = Str::uuid();
            }
        });
    }
}
