<?php

namespace App\Jobs;

use App\Models\Contrato;
use App\Models\ImpresionMasiva;
use App\Models\PagoCamion;
use App\Models\PagoCliente;
use App\Models\PagoProveedor;
use App\Models\Tramo;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;

// Procesa en background lo que antes generaba ImpresionMasivaController::buscar()
// de forma síncrona: con rangos de fecha amplios (muchos vouchers/documentos),
// convertir imágenes a PDF y fusionarlo todo tardaba más que el timeout de
// Nginx (504 Gateway Time-out). Al correr en el worker de colas (disparado por
// el scheduler cada minuto, sin necesitar un proceso persistente en el hosting
// compartido) no hay límite de tiempo de una petición HTTP de por medio.
class GenerarImpresionMasivaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, \App\Http\Controllers\Concerns\SirveArchivoAdjunto;

    public $timeout = 280;
    public $tries = 1;

    public function __construct(private int $impresionMasivaId)
    {
    }

    public function handle(): void
    {
        $impresion = ImpresionMasiva::find($this->impresionMasivaId);
        if (!$impresion) {
            return;
        }

        $impresion->update(['estado' => 'procesando', 'iniciado_at' => now(), 'procesados' => 0]);

        try {
            $desde = $impresion->desde->format('Y-m-d');
            $hasta = $impresion->hasta->format('Y-m-d');
            $documentos = $this->recolectarDocumentos($desde, $hasta, $impresion->tipos);

            if (empty($documentos)) {
                $impresion->update(['estado' => 'sin_documentos']);
                return;
            }

            $impresion->update(['total' => count($documentos)]);

            $ruta = $this->generarPdfUnico($documentos, $impresion, $desde, $hasta);

            $impresion->update(['estado' => 'listo', 'ruta_archivo' => $ruta]);
        } catch (\Throwable $e) {
            $impresion->update(['estado' => 'error', 'error' => $e->getMessage()]);
        }
    }

    private function recolectarDocumentos(string $desde, string $hasta, array $tipos): array
    {
        $documentos = [];

        if (in_array('contratos', $tipos)) {
            Contrato::whereHas('documentos')
                ->whereBetween('fecha_inicio', [$desde, $hasta])
                ->with('documentos')
                ->get()
                ->each(function ($c) use (&$documentos) {
                    foreach ($c->documentos as $doc) {
                        $documentos[] = [
                            'tipo'       => 'Contrato',
                            'referencia' => $c->numero_contrato,
                            'fecha'      => $c->fecha_inicio?->format('d/m/Y'),
                            'archivo'    => $doc->archivo,
                        ];
                    }
                });
        }

        if (in_array('documentos_entrega', $tipos)) {
            Tramo::whereNotNull('documento_entrega')
                ->whereBetween('fecha_llegada', [$desde, $hasta])
                ->with('contratoCamion.contrato')
                ->get()
                ->each(function ($t) use (&$documentos) {
                    $documentos[] = [
                        'tipo'       => 'Documento de entrega',
                        'referencia' => $t->contratoCamion?->contrato?->numero_contrato ?? '—',
                        'fecha'      => $t->fecha_llegada?->format('d/m/Y'),
                        'archivo'    => $t->documento_entrega,
                    ];
                });
        }

        if (in_array('vouchers_proveedor', $tipos)) {
            PagoProveedor::whereNotNull('voucher')
                ->whereBetween('fecha_pago', [$desde, $hasta])
                ->with('contrato')
                ->get()
                ->each(function ($p) use (&$documentos) {
                    $documentos[] = [
                        'tipo'       => 'Voucher pago a proveedor',
                        'referencia' => $p->contrato?->numero_contrato ?? '—',
                        'fecha'      => $p->fecha_pago?->format('d/m/Y'),
                        'archivo'    => $p->voucher,
                    ];
                });
        }

        if (in_array('vouchers_cliente', $tipos)) {
            PagoCliente::whereNotNull('voucher')
                ->whereBetween('fecha_pago', [$desde, $hasta])
                ->with('tramo.contratoCamion.contrato')
                ->get()
                ->each(function ($p) use (&$documentos) {
                    $documentos[] = [
                        'tipo'       => 'Voucher cobro a cliente',
                        'referencia' => $p->tramo?->contratoCamion?->contrato?->numero_contrato ?? '—',
                        'fecha'      => $p->fecha_pago?->format('d/m/Y'),
                        'archivo'    => $p->voucher,
                    ];
                });
        }

        if (in_array('vouchers_camion', $tipos)) {
            PagoCamion::whereNotNull('voucher')
                ->whereBetween('fecha_pago', [$desde, $hasta])
                ->with('contratoCamion.contrato')
                ->get()
                ->each(function ($p) use (&$documentos) {
                    $documentos[] = [
                        'tipo'       => 'Voucher pago de flete',
                        'referencia' => $p->contratoCamion?->contrato?->numero_contrato ?? '—',
                        'fecha'      => $p->fecha_pago?->format('d/m/Y'),
                        'archivo'    => $p->voucher,
                    ];
                });
        }

        return $documentos;
    }

    private function generarPdfUnico(array $documentos, ImpresionMasiva $impresion, string $desde, string $hasta): string
    {
        $indicePdf = Pdf::loadView('pdf.impresion-masiva-indice', [
            'documentos' => $documentos,
            'desde'      => $desde,
            'hasta'      => $hasta,
        ])->setPaper('a4')->output();

        $tmpIndice = tempnam(sys_get_temp_dir(), 'idx_') . '.pdf';
        file_put_contents($tmpIndice, $indicePdf);

        $fpdi = new Fpdi();
        $this->agregarPaginasDesdeArchivo($fpdi, $tmpIndice);
        unlink($tmpIndice);

        foreach ($documentos as $doc) {
            // finally: el avance cuenta también los documentos omitidos (archivo
            // faltante o PDF corrupto), si no la barra nunca llegaría al 100%.
            try {
                $path = Storage::disk('public')->path($doc['archivo']);
                if (!file_exists($path)) continue;

                $mime = mime_content_type($path);

                if (str_starts_with($mime, 'image/')) {
                    $tmpImagen = tempnam(sys_get_temp_dir(), 'img_') . '.pdf';
                    file_put_contents($tmpImagen, $this->imagenComoPdf($path, $mime)->output());
                    $this->agregarPaginasDesdeArchivo($fpdi, $tmpImagen, $doc['referencia']);
                    unlink($tmpImagen);
                } else {
                    // Un PDF corrupto o protegido de un documento viejo no debe
                    // tumbar la fusión completa: se omite y se sigue con el resto.
                    try {
                        $this->agregarPaginasDesdeArchivo($fpdi, $path, $doc['referencia']);
                    } catch (\Throwable $e) {
                        continue;
                    }
                }
            } finally {
                $impresion->increment('procesados');
            }
        }

        $rutaRelativa = 'impresiones_masivas/' . $impresion->uuid . '.pdf';
        Storage::disk('public')->put($rutaRelativa, $fpdi->Output('S'));

        return $rutaRelativa;
    }

    private function agregarPaginasDesdeArchivo(Fpdi $fpdi, string $path, ?string $codigoContrato = null): void
    {
        $totalPaginas = $fpdi->setSourceFile($path);
        for ($p = 1; $p <= $totalPaginas; $p++) {
            $plantilla = $fpdi->importPage($p);
            $tamano = $fpdi->getTemplateSize($plantilla);
            $fpdi->AddPage($tamano['orientation'], [$tamano['width'], $tamano['height']]);
            $fpdi->useTemplate($plantilla);

            if ($codigoContrato) {
                $fpdi->SetFont('Helvetica', '', 8);
                $fpdi->SetTextColor(120, 120, 120);
                $ancho = $fpdi->GetStringWidth($codigoContrato) + 4;
                $fpdi->SetXY($tamano['width'] - $ancho - 5, 5);
                $fpdi->Cell($ancho, 5, $codigoContrato);
            }
        }
    }

}
