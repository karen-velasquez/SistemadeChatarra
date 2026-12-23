<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Wildside\Userstamps\Userstamps;

// Saldo a favor de un contrato que se aplica a otro del mismo proveedor: cuenta como
// pagado en el destino y como "devuelto" en el origen. No mueve dinero de ningún banco.
class CompensacionContrato extends Model
{
    use SoftDeletes, Userstamps;

    protected $table = 'compensaciones_contrato';

    protected $fillable = ['uuid', 'contrato_origen_id', 'contrato_destino_id', 'monto', 'fecha', 'observaciones'];

    protected $casts = [
        'monto' => 'float',
        'fecha' => 'date',
    ];

    protected static function booted(): void
    {
        static::creating(fn ($m) => $m->uuid = $m->uuid ?: (string) Str::uuid());
    }

    public function origen()
    {
        return $this->belongsTo(Contrato::class, 'contrato_origen_id');
    }

    public function destino()
    {
        return $this->belongsTo(Contrato::class, 'contrato_destino_id');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
