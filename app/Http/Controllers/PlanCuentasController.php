<?php

namespace App\Http\Controllers;

use App\Models\PlanCuenta;
use Illuminate\Http\Request;

class PlanCuentasController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $buscar         = trim((string) $request->input('buscar'));
        $soloComercial  = $request->boolean('comercial');

        $cuentas = PlanCuenta::query()
            ->when($buscar !== '', fn ($q) => $q->where(fn ($w) => $w->where('codigo', 'like', "{$buscar}%")->orWhere('nombre', 'like', "%{$buscar}%")))
            ->when($soloComercial, fn ($q) => $q->where(fn ($w) => $w->where('aplica_comercial', true)->orWhere('nivel', 5)))
            ->get()
            ->sort(fn ($a, $b) => PlanCuenta::compararCodigos($a->codigo, $b->codigo))
            ->values();

        return view('contabilidad.plan_cuentas', compact('cuentas', 'buscar', 'soloComercial'));
    }
}
