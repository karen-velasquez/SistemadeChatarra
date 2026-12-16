<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ImpresionMasiva extends Model
{
    protected $table = 'impresiones_masivas';

    protected $fillable = [
        'uuid', 'user_id', 'desde', 'hasta', 'tipos', 'estado', 'total', 'procesados', 'iniciado_at', 'ruta_archivo', 'error',
    ];

    protected $casts = [
        'desde'       => 'date',
        'hasta'       => 'date',
        'tipos'       => 'array',
        'iniciado_at' => 'datetime',
    ];

    // Estimado según el ritmo real hasta ahora (segundos transcurridos / documentos
    // procesados). Es impreciso al inicio — las imágenes tardan más que los PDFs —
    // y se va ajustando a medida que avanza.
    public function getSegundosRestantesAttribute(): ?int
    {
        if ($this->estado !== 'procesando' || !$this->iniciado_at || !$this->total || $this->procesados < 1) {
            return null;
        }
        $transcurridos = max(1, now()->diffInSeconds($this->iniciado_at, true));
        return (int) round($transcurridos / $this->procesados * ($this->total - $this->procesados));
    }

    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = Str::uuid();
            }
        });
    }
}
