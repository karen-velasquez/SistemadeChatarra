<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Wildside\Userstamps\Userstamps;

class RegistroPatrimonio extends Model
{
    use SoftDeletes, Userstamps;

    protected $table = 'registros_patrimonio';

    protected $fillable = ['uuid', 'empresa_id', 'cuenta_codigo', 'fecha', 'monto', 'concepto'];

    protected $casts = [
        'fecha' => 'date',
        'monto' => 'float',
    ];

    protected static function booted(): void
    {
        static::creating(fn ($m) => $m->uuid = $m->uuid ?: (string) Str::uuid());
    }

    public function empresa()
    {
        return $this->belongsTo(Empresa::class);
    }

    public function cuenta()
    {
        return $this->belongsTo(PlanCuenta::class, 'cuenta_codigo', 'codigo');
    }
}
