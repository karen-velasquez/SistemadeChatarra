<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlanCuenta extends Model
{
    protected $table = 'plan_cuentas';

    protected $fillable = ['codigo', 'nombre', 'nivel', 'padre', 'aplica_comercial'];

    protected $casts = ['aplica_comercial' => 'boolean'];

    public const NIVELES = [1 => 'Clase', 2 => 'Grupo', 3 => 'Subgrupo', 4 => 'Cuenta principal', 5 => 'Cuenta analítica'];

    // Ordena códigos segmento por segmento como números (1.2.10 va después de 1.2.9) y cada
    // cuenta antes de sus subcuentas. No se usa <=> entre arrays: PHP compara primero la
    // cantidad de elementos y pondría 3.1.2.004 antes que 3.1.1.002.001.
    public static function compararCodigos(string $a, string $b): int
    {
        $x = explode('.', $a);
        $y = explode('.', $b);
        for ($i = 0, $n = min(count($x), count($y)); $i < $n; $i++) {
            if ((int) $x[$i] !== (int) $y[$i]) {
                return (int) $x[$i] <=> (int) $y[$i];
            }
        }
        return count($x) <=> count($y);
    }
}
