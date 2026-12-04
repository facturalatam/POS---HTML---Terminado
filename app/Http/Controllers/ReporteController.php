<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReporteVentasRequest;
use App\Services\ReporteVentasService;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReporteController extends Controller
{
    public function index(ReporteVentasRequest $request, ReporteVentasService $reportes): View
    {
        $desde = $request->desde();
        $hasta = $request->hasta();

        return view('reportes.index', [
            'desde' => $desde,
            'hasta' => $hasta,
            'filtrado' => $request->filled('desde') || $request->filled('hasta'),
            'porDia' => $reportes->porDia($desde, $hasta),
            'porProducto' => $reportes->porProducto($desde, $hasta),
            'porMedioPago' => $reportes->porMedioPago($desde, $hasta),
        ]);
    }

    public function exportar(ReporteVentasRequest $request, ReporteVentasService $reportes, string $reporte): StreamedResponse
    {
        $desde = $request->desde();
        $hasta = $request->hasta();
        $filas = $reportes->csv($reporte, $desde, $hasta);
        $nombre = 'ventas-por-'.$reporte.'-'.$desde->format('Y-m-d').'-al-'.$hasta->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($filas) {
            $salida = fopen('php://output', 'w');
            // BOM para que Excel abra el archivo en UTF-8
            fwrite($salida, "\xEF\xBB\xBF");
            foreach ($filas as $fila) {
                fputcsv($salida, $fila, ';', '"', '');
            }
            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
