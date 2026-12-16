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

        return response()->json($this->datosProgreso($impresion) + [
            'error' => $impresion->error,
        ]);
    }

    // Alimenta la campanita de notificaciones del header (visible en todos los módulos).
    public function recientes()
    {
        $items = ImpresionMasiva::where('user_id', auth()->id())
            ->where('created_at', '>=', now()->subDay())
            ->latest()
            ->take(5)
            ->get()
            ->map(fn ($i) => $this->datosProgreso($i) + [
                'uuid'  => $i->uuid,
                'rango' => $i->desde->format('d/m/Y') . ' al ' . $i->hasta->format('d/m/Y'),
                'hora'  => $i->created_at->format('H:i'),
            ]);

        return response()->json($items);
    }

    private function datosProgreso(ImpresionMasiva $i): array
    {
        return [
            'estado'             => $i->estado,
            'total'              => $i->total,
            'procesados'         => $i->procesados,
            'segundos_restantes' => $i->segundos_restantes,
            'url'                => $i->estado === 'listo' ? route('impresion_masiva.descargar', $i->uuid) : null,
        ];
    }

    public function descargar(Request $request, string $uuid)
    {
        $impresion = ImpresionMasiva::where('uuid', $uuid)
            ->where('user_id', auth()->id())
            ->where('estado', 'listo')
            ->firstOrFail();

        $path = Storage::disk('public')->path($impresion->ruta_archivo);
        abort_unless(file_exists($path), 404);

        if ($request->boolean('download')) {
            $nombre = 'impresion_masiva_' . $impresion->desde->format('Y-m-d') . '_a_' . $impresion->hasta->format('Y-m-d') . '.pdf';
            return response()->download($path, $nombre);
        }

        return response()->file($path, ['Content-Type' => 'application/pdf']);
    }
}
