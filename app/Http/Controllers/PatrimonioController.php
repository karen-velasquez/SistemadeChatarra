<?php

namespace App\Http\Controllers;

use App\Models\Empresa;
use App\Models\PlanCuenta;
use App\Models\RegistroPatrimonio;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use RealRashid\SweetAlert\Facades\Alert;

// Registro manual del patrimonio de cada empresa (capital, aportes, reservas,
// resultados de gestiones anteriores...): alimenta la clase 3 del Balance General.
class PatrimonioController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $empresas  = Empresa::orderBy('nombre')->get(['id', 'nombre']);
        $empresaId = (int) ($request->input('empresa_id') ?: $empresas->first()?->id);

        $registros = RegistroPatrimonio::with('cuenta')
            ->where('empresa_id', $empresaId)
            ->orderBy('fecha')->orderBy('id')
            ->get();

        return view('contabilidad.patrimonio', [
            'empresas'  => $empresas,
            'empresaId' => $empresaId,
            'registros' => $registros,
            'cuentas'   => self::cuentasPermitidas(),
        ]);
    }

    public function store(Request $request)
    {
        RegistroPatrimonio::create($this->validar($request));
        Alert::success('Guardado', 'Registro de patrimonio creado.');
        return redirect()->route('contabilidad.patrimonio.index', ['empresa_id' => $request->empresa_id]);
    }

    public function update(Request $request, string $uuid)
    {
        $registro = RegistroPatrimonio::where('uuid', $uuid)->firstOrFail();
        $registro->update($this->validar($request));
        Alert::success('Actualizado', 'Registro de patrimonio actualizado.');
        return redirect()->route('contabilidad.patrimonio.index', ['empresa_id' => $registro->empresa_id]);
    }

    public function destroy(string $uuid)
    {
        $registro = RegistroPatrimonio::where('uuid', $uuid)->firstOrFail();
        $registro->delete();
        Alert::success('Eliminado', 'Registro de patrimonio eliminado.');
        return redirect()->route('contabilidad.patrimonio.index', ['empresa_id' => $registro->empresa_id]);
    }

    // Cuentas finales (sin subcuentas) de la clase 3, menos 3.1.4 "Resultados del
    // ejercicio": esa la calcula el sistema a partir del Estado de Resultados.
    public static function cuentasPermitidas(): Collection
    {
        $conHijos = PlanCuenta::whereNotNull('padre')->distinct()->pluck('padre');

        return PlanCuenta::where('codigo', 'like', '3.%')
            ->where('codigo', 'not like', '3.1.4%')
            ->whereNotIn('codigo', $conHijos)
            ->get()
            ->sort(fn ($a, $b) => PlanCuenta::compararCodigos($a->codigo, $b->codigo))
            ->values();
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'empresa_id'    => 'required|exists:empresas,id',
            'cuenta_codigo' => ['required', Rule::in(self::cuentasPermitidas()->pluck('codigo'))],
            'fecha'         => 'required|date',
            'monto'         => ['required', 'numeric', 'not_in:0'],
            'concepto'      => 'required|string|max:255',
        ], [
            'monto.not_in'     => 'El monto no puede ser cero.',
            'cuenta_codigo.in' => 'Elija una cuenta de patrimonio válida (clase 3, salvo Resultados del ejercicio).',
        ]);
    }
}
