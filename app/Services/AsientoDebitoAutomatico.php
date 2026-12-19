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
    private static function movimientosContables(CustomerMovimiento $dea, CustomerMovimiento $pca): array
    {
        return [
            // El movimiento DEA sigue debitando el ahorro, pero se omite su asiento.
            // 'DEA' => $dea,
            'PCA' => $pca,
        ];
    }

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

                $existentes = AsientosHeader::where('company_id', $empresa)->where('status', true)
                    ->whereIn('customer_movimiento_id', $par->pluck('id'))->lockForUpdate()->get();
                $porMovimiento = $existentes->keyBy('customer_movimiento_id');
                if ($existentes->count() !== $porMovimiento->count()) {
                    throw new \DomainException('Hay asientos duplicados. Revisa el historial antes de recalcular.');
                }
                foreach ($existentes as $previo) {
                    if (($previo->manual && $previo->customer_movimiento_id == $origen->id) || $previo->adicional_ahorro || strpos($previo->descripcion, 'DÉBITO AUTOMÁTICO · DEA ') === 0) {
                        throw new \DomainException('Hay asientos manuales o consolidados que requieren revisión.');
                    }
                }

                $planes = self::preparar($dea, $pca, $cuota, $credito);
                $resultado = ['code'=>'200'];
                $avisos = [];
                foreach (self::movimientosContables($dea, $pca) as $tipo=>$movimiento) {
                    $previo = $porMovimiento->get($movimiento->id);
                    // Al recalcular un movimiento, conservar el asiento ya existente del otro.
                    if ($previo && $movimiento->id != $origen->id) {
                        $resultado[$tipo] = $previo->id;
                        continue;
                    }
                    $plan = $planes[$tipo];
                    $pendiente = $plan[3];
                    if ($pendiente && $previo && (!$plan[1] || !$previo->pendiente_contable) && $previo->detalles()->exists()) {
                        throw new \DomainException("Revisa la configuración de $tipo. Se conservó el asiento anterior.");
                    }
                    $asiento = self::guardar($movimiento, $previo, $plan,
                        "$tipo $movimiento->code · $movimiento->type_transaction_name · Cuota $cuota->numero_cuota");
                    $resultado[$tipo] = $asiento->id;
                    if ($pendiente) {
                        AsientosHeader::advertirRevision($asiento, $pendiente);
                        $avisos[] = "$tipo #$asiento->id: $pendiente";
                    } elseif (!AsientosHeader::estaCuadrado($asiento->id)) {
                        AsientosHeader::advertirDescuadre($asiento);
                        $avisos[] = "$tipo #$asiento->id descuadrado.";
                    }
                }
                $resultado['asiento_id'] = $resultado['PCA'];
                $resultado['warning'] = !empty($avisos);
                $resultado['msg'] = "PCA #{$resultado['PCA']}." . ($avisos ? ' ' . implode(' ', $avisos) : '');
                return $resultado;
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
        // Solo al recalcular un borrador anterior. Los pagos nuevos no requieren esa columna.
        if ($asiento->detalle_borrador) {
            $asiento->detalle_borrador = null;
        }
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
        $plantillas = [];
        foreach (self::movimientosContables($dea, $pca) as $tipo=>$movimiento) {
            $configs = ConfigPlanHeader::where('company_id', $empresa)
                ->where('type_transaction_id', $movimiento->type_transaction_id)->where('status', true)->get();
            if ($configs->count() !== 1) {
                throw new \DomainException("Configura una única plantilla activa de $tipo en /configuracion-cuenta.");
            }
            $plantillas[$tipo] = $configs->first();
        }
        $planes = [];
        $haberPca = self::cuentas($plantillas['PCA'], false);
        foreach ($plantillas as $tipo => $config) {
            $debe = self::cuentas($config, true);
            $haber = $tipo === 'PCA' ? $haberPca : self::cuentas($config, false);
            $genericas = $haber->where('campo_foraneo', 'valor_movimiento');
            $desglosarDea = $tipo === 'DEA' && $genericas->isNotEmpty() && $haber->count() > 1;
            if ($desglosarDea) {
                // Solo inferir el rubro cuando la misma cuenta tiene un origen inequívoco.
                foreach ($genericas as $cuenta) {
                    $origen = $haberPca->where('id', $cuenta->id);
                    if ($origen->count() !== 1 || $origen->first()->campo_foraneo !== 'credit_folder_details_id') {
                        throw new \DomainException("Define el origen de la cuenta $cuenta->codigo en el Haber de DEA en /configuracion-cuenta.");
                    }
                    $cuenta->campo_foraneo = 'credit_folder_details_id';
                    $cuenta->campo = $origen->first()->campo;
                }
            }
            // Cada plantilla registra su propio desglose, incluso si comparte cuentas con la otra.
            [$lineas, $suma, $pendiente] = self::distribuir($tipo, $cuota, $credito->cuotas_pagar * 30, $debe, $haber);
            $planes[$tipo] = [$config, $lineas, $suma, $pendiente];
        }
        return $planes;
    }

    private static function cuentas($config, $debe)
    {
        return ConfigPlanDetalle::from('config_plan_detalle as d')->join('plan_cuentas as p', 'p.id', '=', 'd.plan_cuentas_id')
            ->where('d.company_id', $config->company_id)->where('p.company_id', $config->company_id)
            ->where('d.config_plan_header_id', $config->id)->where('d.debe_haber', $debe)
            ->where('d.status', true)->where('p.status', true)->whereNull('p.banco_id')
            ->get(['p.id', 'p.codigo', 'p.tiempo_inicio', 'p.tiempo_fin', 'd.campo', 'd.campo_foraneo']);
    }

    // Reconstruir los rubros pendientes desde la última letra sin arrastre.
    // Se trabaja en centavos sin alterar la tabla de amortización original.
    private static function rubrosPagados(CreditFolderDetail $cuota): array
    {
        $campos = ['interes_mora', 'valor_gasto', 'fondo_desgravamen', 'interes_periodo', 'capital_amortizado'];
        $cadena = [$cuota];
        if ($cuota->faltante_anterior_cuota > 0) {
            $anteriores = CreditFolderDetail::where('company_id', $cuota->company_id)
                ->where('code_folder_header', $cuota->code_folder_header)
                ->where('numero_cuota', '<', $cuota->numero_cuota)
                ->orderByDesc('numero_cuota')->get();
            foreach ($anteriores as $anterior) {
                if ($anterior->status !== 'PAGADA' || $anterior->faltante_prox_cuota <= 0) {
                    break;
                }
                $cadena[] = $anterior;
                if (!$anterior->faltante_anterior_cuota) {
                    break;
                }
            }
        }
        $restos = array_fill_keys($campos, 0);
        foreach (array_reverse($cadena) as $letra) {
            if (array_sum($restos) !== (int) round($letra->faltante_anterior_cuota * 100)) {
                throw new \DomainException('El faltante anterior no coincide con el historial de la letra. Revisa el crédito.');
            }
            $rubros = [];
            foreach ($campos as $campo) {
                $rubros[$campo] = (int) round($letra->{$campo} * 100);
                if ($rubros[$campo] < 0) {
                    throw new \DomainException("Importe negativo en $campo.");
                }
            }
            $diferencia = (int) round(($letra->valor_cuota + $letra->interes_mora) * 100) - array_sum($rubros);
            if (abs($diferencia) > 1 || $rubros['capital_amortizado'] + $diferencia < 0) {
                throw new \DomainException("Revisa el desglose de la letra #$letra->numero_cuota antes de aplicar el abono.");
            }
            $rubros['capital_amortizado'] += $diferencia;
            // El saldo a favor ya se cobró en otra letra. No volver a registrarlo.
            $adelanto = (int) round($letra->saldo_anterior_cuota * 100);
            $disponible = (int) round($letra->valor_pagado * 100);
            $pagados = [];
            foreach ($campos as $campo) {
                $deuda = $rubros[$campo] + $restos[$campo];
                $aplicado = min($adelanto, $deuda);
                $adelanto -= $aplicado;
                $deuda -= $aplicado;
                $pagados[$campo] = min($deuda, $disponible);
                $disponible -= $pagados[$campo];
                $restos[$campo] = $deuda - $pagados[$campo];
            }
            if ($adelanto || $disponible || array_sum($restos) !== (int) round($letra->faltante_prox_cuota * 100)) {
                throw new \DomainException("Los importes de la letra #$letra->numero_cuota no concilian con el abono.");
            }
        }
        return $pagados;
    }

    private static function distribuir($tipo, $cuota, int $dias, $debe, $haber): array
    {
        $total = (int) round($cuota->valor_pagado * 100);
        if ($total <= 0 || count($debe) !== 1 || $debe->first()->campo_foraneo !== 'valor_movimiento') {
            throw new \DomainException("Revisa el importe y la cuenta del Debe de $tipo en /configuracion-cuenta.");
        }
        $ahorro = $debe->first()->id;
        $lineas = [['plan_cuentas_id' => $ahorro, 'debe_haber' => true, 'valor' => $total / 100]];
        if ($haber->count() === 1 && $haber->first()->campo_foraneo === 'valor_movimiento') {
            if ($haber->first()->id == $ahorro) {
                throw new \DomainException("El Debe y el Haber de $tipo usan la misma cuenta.");
            }
            $lineas[] = ['plan_cuentas_id' => $haber->first()->id, 'debe_haber' => false, 'valor' => $total / 100];
            return [$lineas, $total, null];
        }
        $ajustado = $cuota->faltante_prox_cuota > 0 || $cuota->faltante_anterior_cuota > 0 || $cuota->saldo_anterior_cuota > 0;
        $pagados = $ajustado ? self::rubrosPagados($cuota) : [];
        $suma = 0;
        $gastoPendiente = null;
        foreach (['capital_amortizado', 'interes_periodo', 'interes_mora', 'fondo_desgravamen', 'valor_gasto'] as $campo) {
            $centavos = $pagados[$campo] ?? (int) round(($cuota->{$campo} ?? 0) * 100);
            if (!$centavos) {
                continue;
            }
            $opciones = $haber->filter(function ($plan) use ($campo, $dias) {
                return $plan->campo_foraneo === 'credit_folder_details_id' && $plan->campo === $campo
                    && ($campo !== 'capital_amortizado' || ($plan->tiempo_inicio !== null && $dias >= $plan->tiempo_inicio
                        && ($plan->tiempo_fin === null || $dias <= $plan->tiempo_fin)));
            });
            if ($campo === 'valor_gasto' && $centavos > 0 && $opciones->isEmpty()) {
                $gastoPendiente = sprintf('Gastos administrativos pendientes de asignar al Haber: $%.2f.', $centavos / 100);
                continue;
            }
            if ($centavos < 0 || $opciones->count() !== 1 || $opciones->first()->id == $ahorro) {
                throw new \DomainException("Revisa el importe y la cuenta $tipo de $campo para $dias días.");
            }
            $lineas[] = ['plan_cuentas_id' => $opciones->first()->id, 'debe_haber' => false, 'valor' => $centavos / 100];
            $suma += $centavos;
        }
        if ($suma <= 0) {
            throw new \DomainException('La cuota no tiene importes para registrar en el Haber.');
        }
        return [$lineas, $suma, $gastoPendiente];
    }
}
