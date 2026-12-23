<?php

namespace App\Services;

use App\Http\Controllers\Base\BaseController;

class LiquidacionCredito
{
    public static function moraPendientePorCuota($cuotas): array
    {
        $hoy = date('Y-m-d');
        $mora = [];

        foreach ($cuotas as $cuota) {
            if ($cuota->date_vencimiento && $cuota->date_vencimiento < $hoy) {
                $mora[$cuota->id] = (float) BaseController::calculoInteresMoraLetraValorMensual($cuota->id);
            }
        }

        return $mora;
    }

    public static function calcular($credito, $cuotas, ?array $cotizacion = null, bool $incluirMora = true): array
    {
        $limite = $credito->cuotas_pagar <= 12 ? 6 : (int) ceil($credito->cuotas_pagar / 2);
        $hoy = date('Y-m-d');
        $moraPorCuota = $cotizacion === null && $incluirMora ? self::moraPendientePorCuota($cuotas) : [];
        $detalle = [];

        foreach ($cuotas as $cuota) {
            $vencida = $cuota->date_vencimiento && $cuota->date_vencimiento < $hoy;
            $interes = ($vencida || $cuota->numero_cuota <= $limite) ? (float) $cuota->interes_periodo : 0;
            $mora = $cotizacion[$cuota->id]['mora'] ?? $moraPorCuota[$cuota->id] ?? 0;

            $detalle[$cuota->id] = [
                'interes' => $interes,
                'mora' => $mora,
                'total' => round($cuota->capital_amortizado + $cuota->fondo_desgravamen + $interes + $mora, 2),
            ];
        }

        return $detalle;
    }
}
