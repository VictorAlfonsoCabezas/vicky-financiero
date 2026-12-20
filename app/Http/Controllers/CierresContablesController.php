<?php

namespace App\Http\Controllers;

use App\Services\CierreContable;

class CierresContablesController extends Controller
{
    public function index(CierreContable $servicio)
    {
        $cierres = $servicio->historial()->orderByDesc('fin')->orderByDesc('id')
            ->paginate(20, ['id','tipo','inicio','fin','responsable','cerrado_en','observaciones',
                'asientos','debe','haber','resultado','version','reversado_en','autor_reversion','motivo']);

        return view('cierres-contables', compact('cierres'));
    }

    public function reabrir(CierreContable $servicio, $id)
    {
        $otros = $servicio->reabrir($id, request('motivo'));
        $mensaje = "Cierre #$id reversado. Los reportes originales se conservaron.";
        if ($otros->isNotEmpty()) {
            $mensaje .= ' Las fechas cubiertas por otros cierres siguen bloqueadas. Cierres vigentes: #' . $otros->implode(', #');
        }
        return back()->with('reapertura', $mensaje);
    }

    public function descargar(CierreContable $servicio, $id, $tipo)
    {
        abort_unless(in_array($tipo, ['balance','resultados'], true), 404);
        $pdf = $servicio->historial()->where('id', $id)->value('pdf_'.$tipo);
        abort_unless($pdf, 404);

        return response(base64_decode($pdf), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$tipo.'-cierre-'.(int) $id.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
