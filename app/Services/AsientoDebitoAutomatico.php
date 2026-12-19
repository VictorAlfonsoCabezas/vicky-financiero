<?php

namespace App\Services;

use App\Models\AsientosHeader;
use App\Models\ConfigPlanDetalle;
use App\Models\ConfigPlanHeader;
use App\Models\CreditFolderDetail;
use App\Models\CreditFolderHeader;
use App\Models\CustomerMovimiento;
use App\Models\CustomerTipoAhorros;
use App\Models\TipoAhorros;
use App\Models\TypeTransaction;
use Illuminate\Support\Facades\DB;

class AsientoDebitoAutomatico
{
    public static function recalcular(CustomerMovimiento $origen): array
    {
        try {
            return DB::transaction(function () use ($origen) {
                $empresa = $origen->company_id;
                $cuota = CreditFolderDetail::where('company_id', $empresa)->where('status', 'PAGADA')
                    ->lockForUpdate()->find($origen->credit_folder_details_id);
                if (!$cuota || $cuota->tipo_pago !== 'DEBITO AUTOMATICO') {
                    throw new \DomainException('La cuota no registra un pago por débito automático.');
                }
                $credito = CreditFolderHeader::where('company_id', $empresa)->where('code', $cuota->code_folder_header)
                    ->where('customer_id', $origen->customer_id)->find($origen->credit_folder_header_id);
                if (!$credito || $credito->tipo_pago !== 'MENSUAL' || $credito->cuotas_pagar <= 0) {
                    throw new \DomainException('No se pudo determinar el plazo mensual del crédito.');
                }

                // La cuota identifica el par, incluso al recalcular desde el movimiento PCA.
                $tipos = TypeTransaction::where('company_id', $empresa)->whereIn('name_corto', ['DEA', 'PCA'])
                    ->pluck('id', 'name_corto');
                $par = CustomerMovimiento::where('company_id', $empresa)->where('credit_folder_details_id', $cuota->id)
                    ->whereIn('type_transaction_id', $tipos->values())->where('status', true)->lockForUpdate()->get();
                $dea = $par->firstWhere('type_transaction_id', $tipos->get('DEA'));
                $pca = $par->firstWhere('type_transaction_id', $tipos->get('PCA'));
                if ($par->count() !== 2 || !$dea || !$pca || !$par->contains('id', $origen->id)
                    || $dea->date_created !== $pca->date_created) {
                    throw new \DomainException('Se requiere un único par DEA y PCA activo para la misma cuota y fecha.');
                }
                foreach ($par as $movimiento) {
                    if ($movimiento->customer_id != $credito->customer_id || $movimiento->credit_folder_header_id != $credito->id
                        || round($movimiento->valor_movimiento * 100) != round($cuota->valor_pagado * 100)) {
                        throw new \DomainException('El socio, crédito o importe del movimiento no coincide con la cuota.');
                    }
                }

                $planes = self::preparar($dea, $pca, $cuota, $credito);
                $existentes = AsientosHeader::where('company_id', $empresa)->where('status', true)
                    ->whereIn('customer_movimiento_id', $par->pluck('id'))->lockForUpdate()->get();
                $porMovimiento = $existentes->keyBy('customer_movimiento_id');
                if ($existentes->count() !== $porMovimiento->count()) {
                    throw new \DomainException('Hay asientos duplicados para el mismo movimiento.');
                }
                foreach ($existentes as $previo) {
                    if ($previo->manual || $previo->adicional_ahorro) {
                        throw new \DomainException('Hay asientos previos que requieren conciliación manual.');
                    }
                    if (strpos($previo->descripcion, 'DÉBITO AUTOMÁTICO · DEA ') === 0) {
                        throw new \DomainException('El asiento histórico ya consolida DEA y PCA. Requiere revisión antes de separarlo.');
                    }
                }

                $egreso = self::guardar($dea, $porMovimiento->get($dea->id), $planes['DEA'],
                    "EGRESO DEA $dea->code · Débito automático · Cuota $cuota->numero_cuota");
                $ingreso = self::guardar($pca, $porMovimiento->get($pca->id), $planes['PCA'],
                    "INGRESO PCA $pca->code · Pago automático · Cuota $cuota->numero_cuota");
                $ids = ['egreso_id' => $egreso->id, 'ingreso_id' => $ingreso->id];
                if (!AsientosHeader::estaCuadrado($ingreso->id)) {
                    return AsientosHeader::advertirDescuadre($ingreso) + $ids;
                }
                return ['code' => '200', 'msg' => "Egreso #$egreso->id e ingreso #$ingreso->id cuadrados."] + $ids;
            });
        } catch (\DomainException $e) {
            return ['code' => '204', 'msg' => $e->getMessage()];
        }
    }

    private static function guardar(CustomerMovimiento $movimiento, ?AsientosHeader $asiento, array $plan, string $descripcion)
    {
        [$config, $lineas, $haberCentavos] = $plan;
        $empresa = $movimiento->company_id;
        $asiento = $asiento ?: new AsientosHeader();
        $asiento->fill([
            'company_id' => $empresa, 'manual' => false, 'status' => true,
            'fecha_contable' => $movimiento->date_created . ' ' . $movimiento->hour_created,
            'fecha_creacion' => $asiento->fecha_creacion ?: now(),
            'user_created' => $movimiento->user_created_id, 'concepto_id' => $config->concepto_id,
            'config_plan_header_id' => $config->id, 'customer_movimiento_id' => $movimiento->id,
            'descripcion' => $descripcion,
        ])->saveOrFail();
        $asiento->detalles()->delete();
        $centro = AsientosHeader::buscarSedesCentroCostos($movimiento->user_created_id);
        foreach ($lineas as $linea) {
            $asiento->detalles()->create($linea + [
                'company_id' => $empresa, 'sedes_centro_costos_id' => $centro,
                'fecha_contable' => $asiento->fecha_contable, 'fecha_creacion' => now(),
                'user_created' => $movimiento->user_created_id, 'observacion' => $asiento->descripcion, 'status' => true,
            ]);
        }
        // Solo el desfase del desglose admite revisión. Un error de escritura revierte el pago.
        $totales = AsientosHeader::totales($asiento->id);
        if ((int) round($totales['debe'] * 100) !== (int) round($movimiento->valor_movimiento * 100)
            || (int) round($totales['haber'] * 100) !== $haberCentavos) {
            throw new \DomainException('Los importes guardados no coinciden con los movimientos calculados.');
        }
        return $asiento;
    }

    public static function preparar(CustomerMovimiento $dea, CustomerMovimiento $pca, CreditFolderDetail $cuota, CreditFolderHeader $credito): array
    {
        $empresa = $dea->company_id;
        $cuenta = CustomerTipoAhorros::where('company_id', $empresa)->where('customer_id', $credito->customer_id)
            ->findOrFail($dea->customer_tipo_ahorro_id);
        TipoAhorros::where('company_id', $empresa)->findOrFail($cuenta->tipo_ahorros_id);
        $config = self::plantilla($empresa, $dea->type_transaction_id);
        $pago = self::plantilla($empresa, $pca->type_transaction_id);
        $desglose = self::cuentas($pago, false);
        $puente = self::contrapartida($config, $pago, $desglose);
        [$lineas, $haberCentavos] = self::distribuir($cuota, $credito->cuotas_pagar * 30,
            self::cuentas($config, true), $desglose);
        if (in_array($puente->id, array_column($lineas, 'plan_cuentas_id'))) {
            throw new \DomainException('La contrapartida debe ser distinta de las cuentas de ahorro y del desglose del crédito.');
        }

        $total = (int) round($cuota->valor_pagado * 100);
        $contrapartida = ['plan_cuentas_id' => $puente->id, 'valor' => $total / 100];
        $ahorro = array_shift($lineas);
        array_unshift($lineas, $contrapartida + ['debe_haber' => true]);
        return [
            'DEA' => [$config, [$ahorro, $contrapartida + ['debe_haber' => false]], $total],
            'PCA' => [$pago, $lineas, $haberCentavos],
            'codigo_contrapartida' => $puente->codigo,
        ];
    }

    private static function contrapartida($dea, $pca, $desglose)
    {
        $haber = self::cuentas($dea, false);
        $debe = self::cuentas($pca, true)->where('campo_foraneo', 'valor_movimiento');
        $comunes = $haber->where('campo_foraneo', 'valor_movimiento')->whereIn('id', $debe->pluck('id'));
        if ($comunes->count() === 1 && $debe->where('id', $comunes->first()->id)->count() === 1) {
            return $comunes->first();
        }

        // En plantillas antiguas, DEA repite el desglose de PCA. Contabilizarlo
        // solo en el ingreso y compensar el egreso con la misma cuenta del Debe.
        $componentes = $desglose->where('campo_foraneo', 'credit_folder_details_id')
            ->filter(function ($linea) { return !empty($linea->campo); })->pluck('id');
        $repiteDesglose = $haber->isNotEmpty()
            && $haber->pluck('id')->duplicates()->isEmpty()
            && $haber->pluck('id')->diff($componentes)->isEmpty()
            && $componentes->diff($haber->pluck('id'))->isEmpty();
        if ($comunes->isEmpty() && $repiteDesglose && $debe->count() === 1
            && !$componentes->contains($debe->first()->id)) {
            return $debe->first();
        }

        throw new \DomainException('Revisa /configuracion-cuenta. No se pudo identificar una contrapartida única para DEA y PCA. Verifica las cuentas activas sin banco con origen valor_movimiento.');
    }

    private static function plantilla($empresa, $tipo)
    {
        $configs = ConfigPlanHeader::where('company_id', $empresa)->where('type_transaction_id', $tipo)
            ->where('status', true)->get();
        if ($configs->count() !== 1) {
            throw new \DomainException('Configura una plantilla activa para DEA y otra para PCA.');
        }
        return $configs->first();
    }

    private static function cuentas($config, $debe)
    {
        return ConfigPlanDetalle::from('config_plan_detalle as d')->join('plan_cuentas as p', 'p.id', '=', 'd.plan_cuentas_id')
            ->where('d.company_id', $config->company_id)->where('p.company_id', $config->company_id)
            ->where('d.config_plan_header_id', $config->id)->where('d.debe_haber', $debe)
            ->where('d.status', true)->where('p.status', true)->whereNull('p.banco_id')
            ->get(['p.id', 'p.codigo', 'p.tiempo_inicio', 'p.tiempo_fin', 'd.campo', 'd.campo_foraneo']);
    }

    private static function distribuir($cuota, int $dias, $debe, $haber): array
    {
        $total = (int) round($cuota->valor_pagado * 100);
        if ($total <= 0 || count($debe) !== 1 || $debe->first()->campo_foraneo !== 'valor_movimiento') {
            throw new \DomainException('Revisa el importe y la cuenta de ahorro del Debe de DEA en /configuracion-cuenta.');
        }
        $ahorro = $debe->first()->id;
        $lineas = [['plan_cuentas_id' => $ahorro, 'debe_haber' => true, 'valor' => $total / 100]];
        $suma = 0;
        foreach (['capital_amortizado', 'interes_periodo', 'interes_mora', 'fondo_desgravamen', 'valor_gasto'] as $campo) {
            $centavos = (int) round(($cuota->{$campo} ?? 0) * 100);
            if (!$centavos) {
                continue;
            }
            $opciones = $haber->filter(function ($plan) use ($campo, $dias) {
                return $plan->campo_foraneo === 'credit_folder_details_id' && $plan->campo === $campo
                    && ($campo !== 'capital_amortizado' || ($plan->tiempo_inicio !== null && $dias >= $plan->tiempo_inicio
                        && ($plan->tiempo_fin === null || $dias <= $plan->tiempo_fin)));
            });
            if ($centavos < 0 || $opciones->count() !== 1 || $opciones->first()->id == $ahorro) {
                throw new \DomainException("Revisa el importe y la cuenta PCA de $campo para $dias días.");
            }
            $lineas[] = ['plan_cuentas_id' => $opciones->first()->id, 'debe_haber' => false, 'valor' => $centavos / 100];
            $suma += $centavos;
        }
        if ($suma <= 0) {
            throw new \DomainException('La cuota no tiene importes para registrar en el Haber.');
        }
        return [$lineas, $suma];
    }
}
