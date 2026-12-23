<?php

namespace App\Models;

use Illuminate\Support\Str;
use Wildside\Userstamps\Userstamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\CuentaEmpresa;

class PagoProveedor extends Model
{
    use SoftDeletes, Userstamps;

    protected $table = 'pagos_proveedor';

    protected $fillable = [
        'lote_pago_id',
        'contrato_id',
        'tipo_pago',
        'monto',
        'moneda_pago',
        'tipo_cambio',
        'fecha_pago',
        'metodo_pago',
        'codigo_seguimiento',
        'numero_boleta',
        'cuenta_origen_id',
        'cuenta_destino_id',
        'observaciones',
        'voucher',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'monto'       => 'decimal:2',
        'tipo_cambio' => 'decimal:4',
        'fecha_pago'  => 'date',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(fn($m) => $m->uuid = Str::uuid()->toString());

        // Un contrato con los pagos cerrados no admite pagos nuevos ni cambios que muevan su
        // saldo, venga de donde venga (pago individual, pago masivo, lotes). Se valida aquí,
        // en un solo lugar, para que ningún camino lo saltee.
        static::saving(fn ($pago) => self::verificarPagosAbiertos($pago));
        static::deleting(fn ($pago) => self::verificarPagosAbiertos($pago, true));
    }

    private static function verificarPagosAbiertos(self $pago, bool $eliminando = false): void
    {
        // Cargar voucher o código de transferencia de un pago ya hecho no cambia el saldo: se permite.
        $cambiaSaldo = $eliminando || !$pago->exists || $pago->isDirty(['monto', 'moneda_pago', 'tipo_cambio', 'contrato_id']);
        if (!$cambiaSaldo) {
            return;
        }

        $cerrado = Contrato::whereIn('id', array_filter([$pago->contrato_id, $pago->getOriginal('contrato_id')]))
            ->where('pagos_cerrados', true)
            ->value('numero_contrato');

        if ($cerrado) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'contrato_id' => "El contrato {$cerrado} tiene los pagos cerrados. Reabra sus pagos para registrar, editar o eliminar pagos.",
            ]);
        }
    }

    public function contrato()
    {
        return $this->belongsTo(Contrato::class, 'contrato_id');
    }

    public function cuentaOrigen()
    {
        return $this->belongsTo(CuentaEmpresa::class, 'cuenta_origen_id');
    }

    public function cuentaDestino()
    {
        return $this->belongsTo(CuentaBancaria::class, 'cuenta_destino_id');
    }

    // Monto convertido a la moneda del contrato para calcular saldo
    public function getMontoEnMonedaContratoAttribute(): float
    {
        $monedaContrato = $this->contrato->moneda ?? 'BOB';
        $monto = (float) $this->monto;
        $tc    = (float) $this->tipo_cambio ?: 1;

        if ($this->moneda_pago === $monedaContrato) {
            return $monto;
        }
        // Si pagué en BOB y el contrato es en otra moneda, divido por TC
        if ($monedaContrato !== 'BOB' && $this->moneda_pago === 'BOB') {
            return $tc > 0 ? round($monto / $tc, 2) : 0;
        }
        // Cualquier otro caso: convierto a BOB
        return round($monto * $tc, 2);
    }

    public function getTipoPagoLabelAttribute(): string
    {
        return match($this->tipo_pago) {
            'adelanto'   => 'Adelanto',
            'parcial'    => 'Parcial',
            'pago_final' => 'Pago Final',
            default      => $this->tipo_pago,
        };
    }
}
