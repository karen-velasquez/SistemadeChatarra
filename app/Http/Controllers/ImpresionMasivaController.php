<?php

namespace App\Http\Controllers;

use App\Jobs\GenerarImpresionMasivaJob;
use App\Models\ImpresionMasiva;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ImpresionMasivaController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        return view('impresion_masiva.index');
    }

    // Antes generaba el PDF completo de forma síncrona dentro de esta misma
    // petición HTTP: con rangos de fechas amplios (muchos documentos/vouchers),
    // la conversión de imágenes y fusión del PDF tardaba más que el timeout de
    // Nginx (504 Gateway Time-out). Ahora solo crea el registro y despacha el
    // trabajo a la cola; el frontend hace polling a estado() hasta que termine.
    public function buscar(Request $request)
    {
        $data = $request->validate([
            'desde' => 'required|date',
            'hasta' => 'required|date|after_or_equal:desde',
            'tipos' => 'required|array|min:1',
            'tipos.*' => 'in:contratos,documentos_entrega,vouchers_proveedor,vouchers_cliente,vouchers_camion',
        ]);

        $impresion = ImpresionMasiva::create([
            'user_id' => auth()->id(),
            'desde'   => $data['desde'],
            'hasta'   => $data['hasta'],
            'tipos'   => $data['tipos'],
            'estado'  => 'pendiente',
        ]);

        GenerarImpresionMasivaJob::dispatch($impresion->id);

        return response()->json(['uuid' => $impresion->uuid]);
    }

    public function estado(string $uuid)
    {
        $impresion = ImpresionMasiva::where('uuid', $uuid)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        return response()->json([
            'estado' => $impresion->estado,
            'url'    => $impresion->estado === 'listo' ? route('impresion_masiva.descargar', $impresion->uuid) : null,
            'error'  => $impresion->error,
        ]);
    }

    public function descargar(string $uuid)
    {
        $impresion = ImpresionMasiva::where('uuid', $uuid)
            ->where('user_id', auth()->id())
            ->where('estado', 'listo')
            ->firstOrFail();

        $path = Storage::disk('public')->path($impresion->ruta_archivo);
        abort_unless(file_exists($path), 404);

        return response()->file($path, ['Content-Type' => 'application/pdf']);
    }
}
