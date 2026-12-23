<?php

namespace App\Models;

use Illuminate\Support\Str;
use Wildside\Userstamps\Userstamps;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Contrato extends Model implements Auditable
{
    use HasFactory, Userstamps, SoftDeletes;
    use \OwenIt\Auditing\Auditable;

    protected $table = 'contratos';

    protected $fillable = [
        'numero_contrato',
        'tipo_contrato',
        'cliente_id',
        'proveedor_id',
        'fecha_inicio',
        'fecha_fin',
        'cantidad_camiones',
        'toneladas_contrato',
        'costo_unitario',
        'monto_total',
        'moneda',
        'tipo_cambio',
        'estado',
        'envios_cerrados',
        'envios_cerrados_at',
        'pagos_cerrados',
        'pagos_cerrados_at',
        'documento_pdf',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'fecha_inicio'        => 'date',
        'fecha_fin'           => 'date',
        'monto_total'         => 'decimal:2',
        'tipo_cambio'         => 'decimal:4',
        'toneladas_contrato'  => 'decimal:3',
        'costo_unitario'      => 'decimal:2',
        'envios_cerrados'     => 'boolean',
        'envios_cerrados_at'  => 'datetime',
        'pagos_cerrados'      => 'boolean',
        'pagos_cerrados_at'   => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            $model->uuid            = Str::uuid()->toString();
            $model->numero_contrato = self::generarNumero();
        });
    }

    /**
     * Número correlativo que reinicia cada mes: CT{MM}{AA}-{NNN}.
     * Por ejemplo CT0126-001 para el primero de enero de 2026.
     * Los contratos anteriores conservan el formato viejo (CTR-AAAA-NNN);
     * como el prefijo es distinto, no interfieren con este conteo.
     */
    public static function generarNumero(): string
    {
        // now() y no date(): respeta la zona horaria de la app y es testeable
        $prefijo = 'CT' . now()->format('my');   // mes y año de creación: CT0826

        $ultimo = self::withTrashed()
            ->where('numero_contrato', 'like', "{$prefijo}-%")
            ->max('numero_contrato');

        $correlativo = 1;
        if ($ultimo) {
            $partes      = explode('-', $ultimo);
            $correlativo = (int) end($partes) + 1;
        }

        return sprintf('%s-%03d', $prefijo, $correlativo);
    }

    public function cliente()
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    public function proveedor()
    {
        return $this->belongsTo(Proveedor::class, 'proveedor_id');
    }

    public function contratoCamiones()
    {
        return $this->hasMany(ContratoCamion::class, 'contrato_id');
    }

    public function usuarioCreador()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function usuarioActualizador()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function pagosProveedor()
    {
        return $this->hasMany(PagoProveedor::class, 'contrato_id');
    }

    public function gastosExtras()
    {
        return $this->hasMany(GastoExtra::class, 'contrato_id');
    }

    public function documentos()
    {
        return $this->hasMany(ContratoDocumento::class, 'contrato_id')->orderBy('created_at');
    }

    // Saldo a favor que este contrato aplicó a otro (se resta de lo pagado aquí).
    public function compensacionesSalientes()
    {
        return $this->hasMany(CompensacionContrato::class, 'contrato_origen_id');
    }

    // Saldo a favor de otro contrato aplicado a este (cuenta como pagado aquí).
    public function compensacionesEntrantes()
    {
        return $this->hasMany(CompensacionContrato::class, 'contrato_destino_id');
    }

    // Pagos más compensaciones recibidas, menos compensaciones entregadas a otros contratos.
    public function getTotalPagadoProveedorAttribute(): float
    {
        $moneda = $this->moneda ?? 'BOB';
        $pagado = (float) $this->pagosProveedor()
            ->whereNull('deleted_at')
            ->get()
            ->sum(function ($p) use ($moneda) {
                $monto = (float) $p->monto;
                $tc    = (float) $p->tipo_cambio ?: 1;
                if ($p->moneda_pago === $moneda) return $monto;
                if ($moneda !== 'BOB' && $p->moneda_pago === 'BOB') return $tc > 0 ? $monto / $tc : 0;
                return round($monto * $tc, 2);
            });

        $suma = fn (string $relacion) => (float) ($this->relationLoaded($relacion) ? $this->$relacion->sum('monto') : $this->$relacion()->sum('monto'));

        return $pagado + $suma('compensacionesEntrantes') - $suma('compensacionesSalientes');
    }

    // Saldo con signo: positivo = se le debe al proveedor; negativo = saldo a favor (se le pagó de más).
    public function getSaldoNetoProveedorAttribute(): float
    {
        return round((float) $this->monto_total - $this->total_pagado_proveedor, 2);
    }

    public function getSaldoPendienteProveedorAttribute(): float
    {
        return max(0, (float) $this->monto_total - $this->total_pagado_proveedor);
    }

    // Toneladas declaradas por el proveedor (suma peso_declarado de tramos raíz)
    public function getToneladasAsignadasAttribute(): float
    {
        return (float) $this->contratoCamiones()->where('activo', true)->sum('toneladas');
    }

    // Toneladas declaradas por el proveedor (suma peso_salida de tramos raíz — camiones padre)
    public function getToneladasDeclaradasAttribute(): float
    {
        $total = 0;
        foreach ($this->contratoCamiones()->where('activo', true)->get() as $cc) {
            $total += $cc->tramos()
                ->whereDoesntHave('tramoPadre')
                ->where('activo', true)
                ->sum('peso_salida');
        }
        return (float) $total;
    }

    // Toneladas realmente entregadas al cliente (suma peso_llegada de tramos finales Entregado)
    public function getToneladasEntregadasAttribute(): float
    {
        $total = 0;
        foreach ($this->contratoCamiones()->where('activo', true)->get() as $cc) {
            $total += $cc->tramos()
                ->whereDoesntHave('tramosHijos')
                ->where('estado', 'Entregado')
                ->where('activo', true)
                ->sum('peso_llegada');
        }
        return (float) $total;
    }

    // Toneladas en tránsito (tramos finales activos aún no entregados)
    public function getToneladasEnTransitoAttribute(): float
    {
        $total = 0;
        foreach ($this->contratoCamiones()->where('activo', true)->get() as $cc) {
            $total += $cc->tramos()
                ->whereDoesntHave('tramosHijos')
                ->whereIn('estado', ['En ruta', 'Transbordando'])
                ->where('activo', true)
                ->sum('peso_salida');
        }
        return (float) $total;
    }

    // Porcentaje de toneladas entregadas respecto al total pactado
    public function getPorcentajeToneladasAttribute(): float
    {
        if (!$this->toneladas_contrato || $this->toneladas_contrato == 0) return 0;
        return min(100, round(($this->toneladas_entregadas / $this->toneladas_contrato) * 100, 1));
    }

    // Diferencia entre toneladas declaradas por el proveedor y las llegadas al cliente
    // Negativo = merma (proveedor debe), Positivo = excedente
    public function getDiferenciaLiquidacionAttribute(): float
    {
        return round($this->toneladas_entregadas - $this->toneladas_declaradas, 3);
    }

    // Diferencia entre toneladas llegadas y las pactadas en el contrato
    // Negativo = merma (llegó menos de lo pactado), Positivo = excedente (llegó más)
    public function getDiferenciaPactadoLlegadoAttribute(): float
    {
        return round($this->toneladas_entregadas - $this->toneladas_contrato, 3);
    }

    // Clientes únicos a los que se entregó carga en este contrato
    public function getClientesEntregadosAttribute()
    {
        $clienteIds = collect();
        foreach ($this->contratoCamiones as $cc) {
            $ids = $cc->tramos()
                ->whereDoesntHave('tramosHijos')
                ->where('estado', 'Entregado')
                ->whereNotNull('cliente_id')
                ->pluck('cliente_id');
            $clienteIds = $clienteIds->merge($ids);
        }
        return Cliente::whereIn('id', $clienteIds->unique())->orderBy('nombre')->get();
    }

    // Tipos de material (Chatarra/Fundido) entregados en este contrato
    public function getTiposChatarraEntregadosAttribute()
    {
        $tipos = collect();
        foreach ($this->contratoCamiones as $cc) {
            $tipos = $tipos->merge(
                $cc->tramos()
                    ->whereDoesntHave('tramosHijos')
                    ->where('estado', 'Entregado')
                    ->whereNotNull('tipo_chatarra')
                    ->pluck('tipo_chatarra')
            );
        }
        return $tipos->unique()->values();
    }
}
