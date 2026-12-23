<?php

namespace Tests\Unit;

use App\Services\LiquidacionCredito;
use PHPUnit\Framework\TestCase;

class LiquidacionCreditoTest extends TestCase
{
    public function test_incluye_interes_fuera_del_limite_solo_si_la_cuota_esta_vencida()
    {
        $credito = (object) ['cuotas_pagar' => 36];
        $cuota = (object) [
            'id' => 1, 'numero_cuota' => 19, 'date_vencimiento' => date('Y-m-d', strtotime('yesterday')),
            'interes_periodo' => '16.33', 'capital_amortizado' => 83.30, 'fondo_desgravamen' => 1,
        ];
        $detalle = LiquidacionCredito::calcular($credito, [$cuota], [1 => ['mora' => 9.96]]);
        $this->assertSame(16.33, $detalle[1]['interes']);
        $this->assertSame(110.59, $detalle[1]['total']);

        foreach (['today', 'tomorrow'] as $fecha) {
            $cuota->date_vencimiento = date('Y-m-d', strtotime($fecha));
            $detalle = LiquidacionCredito::calcular($credito, [$cuota]);
            $this->assertEquals(0, $detalle[1]['interes']);
        }

        $cuota->numero_cuota = 18;
        $detalle = LiquidacionCredito::calcular($credito, [$cuota]);
        $this->assertSame(16.33, $detalle[1]['interes']);
    }
}
