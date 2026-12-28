<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\User;
use Illuminate\Support\Facades\Log;

class AsientosHeader extends Model
{
    protected $table = 'asientos_header';
    protected $casts = ['detalle_borrador' => 'array'];
    protected $fillable = [
        'company_id',
        'manual',
        'fecha_contable',
        'fecha_creacion',
        'user_created',
        'concepto_id',
        'config_plan_header_id',
        'descripcion',
        'observacion',
        'customer_movimiento_id',
        'adicional_ahorro',
        'gasto_id',
        'descargo_bovedas_header_id',
        'status',
    ];

    // Contexto para operaciones generales que no tienen movimiento propio.
    public $contextoObservacion = [];

    protected static function boot()
    {
        parent::boot();
        static::saving(function ($asiento) {
            if (!$asiento->exists || !$asiento->observacion || $asiento->contextoObservacion
                || $asiento->customer_movimiento_id || $asiento->gasto_id || $asiento->descargo_bovedas_header_id
                || $asiento->isDirty(['descripcion', 'customer_movimiento_id', 'gasto_id', 'descargo_bovedas_header_id', 'config_plan_header_id'])) {
                $asiento->observacion = \App\Services\ObservacionAsiento::generar($asiento);
            }
            $asiento->descripcion = \App\Services\ObservacionAsiento::corregirTexto($asiento->descripcion);
            $asiento->observacion = \App\Services\ObservacionAsiento::corregirTexto($asiento->observacion);
        });
    }

    public static function diarioGasto($id)
    {
        // Los egresos también llevan gasto_id, pero tienen movimiento propio.
        return self::where('company_id', Auth::user()->company_id)
            ->where('gasto_id', $id)
            ->whereNull('customer_movimiento_id')
            ->where('status', true);
    }

    public function company()
    {
        return $this->belongsTo('App\Models\Company', 'company_id');
    }

    public function lineasBorrador()
    {
        return collect($this->detalle_borrador)->map(function ($linea) {
            return new AsientosDetalle($linea + [
                'asientos_header_id' => $this->id,
                'fecha_contable' => $this->fecha_contable,
                'user_created' => $this->user_created,
                'status' => false,
            ]);
        });
    }

    public function detalles()
    {
        return $this->hasMany(AsientosDetalle::class, 'asientos_header_id', 'id')
            ->orderBy('debe_haber', 'DESC')
            ->orderBy('id');
    }

    public function concepto()
    {
        return $this->belongsTo('App\Models\Conceptos', 'concepto_id');
    }

    public function customerMovimiento()
    {
        return $this->belongsTo('App\Models\CustomerMovimiento', 'customer_movimiento_id');
    }

    public function configPlanHeader()
    {
        return $this->belongsTo('App\Models\ConfigPlanHeader', 'config_plan_header_id');
    }

    public function getNombreTransaccionAttribute()
    {
        if ($this->config_plan_header_id) {
            return optional(optional($this->configPlanHeader)->typeTransaction)->name ?? 'Asiento General';
        }
        if ($this->customer_movimiento_id) {
            return optional(optional($this->customerMovimiento)->typeTransaction)->name ?? 'Movimiento Cliente';
        }
        return 'FACTURA DE PROVEEDORES';
    }

    public static function recalcularAsientos($id, $table = 'customer_movimientos', $general = false, $typeTransaction = null)
    {
        if (!in_array($table, ['customer_movimientos', 'gastos'], true)) {
            return ['code' => '400', 'msg' => 'El origen contable no es valido.'];
        }
        $company = Company::find(Auth::user()->company_id);
        $origen = $general
            ? self::where('company_id', Auth::user()->company_id)->find($id)
            : ($table === 'gastos' ? Gastos::where('company_id', Auth::user()->company_id)->find($id)
                : CustomerMovimiento::where('company_id', Auth::user()->company_id)->find($id));
        if (!$origen) {
            return ['code' => '404', 'msg' => 'No existe el registro de origen para generar el asiento.'];
        }
        $fecha = $general ? $origen->fecha_contable
            : ($table === 'gastos' ? ($origen->fecha_emision ?: $origen->fecha_aprobacion) : $origen->date_created);
        if (!$general && $table === 'customer_movimientos' && $origen->gastos_id
            && TypeTransaction::where('company_id', $origen->company_id)
                ->where('id', $origen->type_transaction_id)->where('name_corto', 'PPR')->exists()) {
            // La fecha del movimiento conserva el día real del pago.
            $fecha = Gastos::where('company_id', $origen->company_id)
                ->where('id', $origen->gastos_id)->value('fecha_emision') ?: $fecha;
        }
        if ($company && !$company->puedeContabilizar($fecha)) {
            return ['code' => '200', 'skipped' => true, 'msg' => 'La contabilidad no aplica para la fecha de esta operacion.'];
        }
        if (in_array($origen->status, [false, 0, '0'], true)) {
            return ['code' => '200', 'skipped' => true, 'msg' => 'No se genera asiento para una operacion anulada.'];
        }
        if (!$company) {
            return ['code' => '404', 'msg' => 'No existe la empresa de la operacion.'];
        }

        if (!$general && $table === 'customer_movimientos' && $origen->credit_folder_header_id
            && $origen->customer_tipo_ahorro_id
            && strpos((string) $origen->observation, CustomerMovimiento::ACREDITACION_ENCAJE) === 0) {
            return self::contabilizarAcreditacionEncaje($origen);
        }

        if (!$general && $table === 'customer_movimientos' && $origen->credit_folder_details_id) {
            $tipo = TypeTransaction::where('company_id', $company->id)->find($origen->type_transaction_id);
            if ($tipo && in_array($tipo->name_corto, ['DEA', 'PCA'], true)) {
                return \App\Services\AsientoDebitoAutomatico::recalcular($origen);
            }
        }

        $resultado = self::recalcularAsientosConfigurados($id, $table, $general, $typeTransaction, $fecha);
        if (in_array($resultado['code'] ?? null, ['201', '202', '204', '500'], true)) {
            $resultado = self::crearAsientoPendiente($id, $table, $resultado['msg'], $general, $fecha);
        }
        if (!$general && $table === 'customer_movimientos' && $origen->config_plan_ahorro_id
            && !$origen->config_plan_regla_id && FormasPago::esTransferenciaDelMovimiento($origen)) {
            $aviso = self::contabilizarAdicionalAhorro($origen);
            if ($aviso) return $aviso;
        }
        return $resultado;
    }

    private static function registrarImporteAhorro($asientosHeader, $movimientos, $configDetalle)
    {
        // Una plantilla adicional con un par fijo define sus propias cuentas.
        // Las reglas y las plantillas con alternativas requieren seleccionar el banco.
        $parFijo = $asientosHeader->adicional_ahorro
            && $configDetalle->count() === 2
            && $configDetalle->where('debe_haber', 1)->count() === 1
            && $configDetalle->where('debe_haber', 0)->count() === 1;
        $lineas = [];
        foreach ($configDetalle as $detalle) {
            if ($detalle->tabla || !in_array($detalle->campo_foraneo, [null, '', 'valor', 'valor_movimiento'], true)) {
                return ['code' => '204', 'msg' => 'La configuración debe usar el importe del movimiento.'];
            }
            $plan = PlanCuentas::where('company_id', $movimientos->company_id)->where('status', true)
                ->find($detalle->plan_cuentas_id);
            if (!$plan) {
                return ['code' => '204', 'msg' => 'La configuración contiene una cuenta contable inexistente o inactiva.'];
            }
            if (!$parFijo && (($plan->banco_id && $plan->banco_id != $movimientos->banco_id)
                || ($movimientos->banco_id && self::esCuentaCaja($plan)))) {
                continue;
            }
            $lado = (int) $detalle->debe_haber;
            if (isset($lineas[$lado])) {
                return ['code' => '204', 'msg' => 'Hay varias cuentas aplicables al mismo lado del asiento.'];
            }
            $lineas[$lado] = $plan->id;
        }
        if (!isset($lineas[0], $lineas[1]) || $lineas[0] == $lineas[1]) {
            return ['code' => '204', 'msg' => 'Revise el Debe, el Haber y el banco del movimiento.'];
        }
        DB::transaction(function () use ($asientosHeader, $movimientos, $lineas) {
            $asientosHeader->detalles()->delete();
            foreach ($lineas as $lado => $planId) {
                AsientosDetalle::create([
                    'company_id' => $movimientos->company_id,
                    'asientos_header_id' => $asientosHeader->id,
                    'plan_cuentas_id' => $planId,
                    'valor' => $movimientos->valor_movimiento,
                    'sedes_centro_costos_id' => self::buscarSedesCentroCostos($movimientos->user_created_id),
                    'debe_haber' => $lado,
                    'fecha_contable' => $asientosHeader->fecha_contable,
                    'fecha_creacion' => now(),
                    'user_created' => $movimientos->user_created_id,
                    'observacion' => $movimientos->observation,
                    'status' => true,
                ]);
            }
        });
    }

    private static function contabilizarAdicionalAhorro(CustomerMovimiento $movimiento)
    {
        return DB::transaction(function () use ($movimiento) {
            $empresa = $movimiento->company_id;
            $config = ConfigPlanHeader::where('company_id', $empresa)->where('status', true)
                ->find($movimiento->config_plan_ahorro_id);
            $asiento = self::firstOrNew([
                'company_id' => $empresa, 'customer_movimiento_id' => $movimiento->id, 'adicional_ahorro' => true,
            ]);
            $asiento->manual = false;
            $asiento->status = true;
            $asiento->fecha_creacion = $asiento->fecha_creacion ?: now();
            $asiento->fecha_contable = $movimiento->date_created . ' ' . $movimiento->hour_created;
            $asiento->user_created = $movimiento->user_created_id;
            $asiento->descripcion = 'ASIENTO ADICIONAL DE AHORRO - ' . ($movimiento->type_transaction_action === 'R' ? 'RETIRO' : 'DEPÓSITO');
            if (!$config) {
                return self::advertirRevision($asiento, 'Configuración adicional de ahorro ausente o inactiva.');
            }
            $asiento->config_plan_header_id = $config->id;
            $asiento->concepto_id = $config->concepto_id;
            $asiento->save();
            $detalles = $config->detalles()->where('company_id', $empresa)->where('status', true)->get();
            $error = self::registrarImporteAhorro($asiento, $movimiento, $detalles);
            if ($error) return self::advertirRevision($asiento, $error['msg']);
            if (!self::estaCuadrado($asiento->id)) return self::advertirDescuadre($asiento);
        });
    }

    private static function contabilizarAcreditacionEncaje(CustomerMovimiento $movimiento): array
    {
        return DB::transaction(function () use ($movimiento) {
            $companyId = $movimiento->company_id;
            $cuentasCartera = AsientosDetalle::query()
                ->join('asientos_header as cabecera', 'cabecera.id', '=', 'asientos_detalle.asientos_header_id')
                ->join('customer_movimientos as entrega', 'entrega.id', '=', 'cabecera.customer_movimiento_id')
                ->join('type_transactions as tipo', 'tipo.id', '=', 'entrega.type_transaction_id')
                ->where('cabecera.company_id', $companyId)->where('cabecera.status', true)
                ->where('entrega.company_id', $companyId)
                ->where(function ($query) {
                    $query->where('entrega.status', true)->orWhereNull('entrega.status');
                })
                ->where('entrega.credit_folder_header_id', $movimiento->credit_folder_header_id)
                ->where('tipo.company_id', $companyId)->where('tipo.name_corto', 'ENC')
                ->where('asientos_detalle.company_id', $companyId)
                ->where('asientos_detalle.debe_haber', true)->where('asientos_detalle.status', true)
                ->distinct()->pluck('asientos_detalle.plan_cuentas_id');

            $configuracion = ConfigPlanHeader::where('company_id', $companyId)->where('status', true)
                ->where('type_transaction_id', $movimiento->type_transaction_id)->orderBy('id')->first();
            $cuentasEncaje = $configuracion
                ? $configuracion->detalles()->join('plan_cuentas', 'plan_cuentas.id', '=', 'config_plan_detalle.plan_cuentas_id')
                    ->where('config_plan_detalle.company_id', $companyId)->where('config_plan_detalle.status', true)
                    ->where('config_plan_detalle.debe_haber', false)
                    ->where('plan_cuentas.company_id', $companyId)->where('plan_cuentas.status', true)
                    ->distinct()->pluck('plan_cuentas.id')
                : collect();

            $asiento = self::firstOrNew([
                'company_id' => $companyId,
                'customer_movimiento_id' => $movimiento->id,
                'status' => true,
            ]);
            $asiento->fill([
                'manual' => false,
                'fecha_contable' => $movimiento->date_created . ' ' . $movimiento->hour_created,
                'fecha_creacion' => date('Y-m-d H:i:s'),
                'user_created' => $movimiento->user_created_id,
                'concepto_id' => optional($configuracion)->concepto_id,
                'config_plan_header_id' => optional($configuracion)->id,
                'descripcion' => $movimiento->observation,
            ]);
            $asiento->save();
            $asiento->detalles()->delete();

            if ($cuentasCartera->count() !== 1 || $cuentasEncaje->count() !== 1
                || (int) $cuentasCartera->first() === (int) $cuentasEncaje->first()) {
                return self::advertirRevision($asiento, 'Se requiere una cuenta de cartera en la entrega y una cuenta Haber distinta en la configuración contable de Nota de crédito (DNC).');
            }

            $datosDetalle = self::datosDetalleAcreditacionEncaje($asiento, $movimiento);
            $asiento->detalles()->createMany([
                [
                    'plan_cuentas_id' => $cuentasCartera->first(),
                    'debe_haber' => true,
                ] + $datosDetalle,
                [
                    'plan_cuentas_id' => $cuentasEncaje->first(),
                    'debe_haber' => false,
                ] + $datosDetalle,
            ]);

            return ['code' => '200', 'msg' => 'Se contabilizó la acreditación del encaje.'];
        });
    }

    private static function datosDetalleAcreditacionEncaje(self $asiento, CustomerMovimiento $movimiento): array
    {
        return [
            'company_id' => $asiento->company_id,
            'valor' => $movimiento->valor_movimiento,
            'fecha_contable' => $asiento->fecha_contable,
            'fecha_creacion' => $asiento->fecha_creacion,
            'user_created' => $asiento->user_created,
            'observacion' => $movimiento->observation,
            'status' => true,
        ];
    }

    private static function recalcularAsientosConfigurados($id, $table, $general, $typeTransaction, $fecha)
    {
        // Mensaje por defecto
        $data = [
            'code' => '202',
            'msg' => 'No se recalcula, configurar periodos contables y fechas de inicio de contabilidad'
        ];

        $company = Company::find(Auth::user()->company_id);
        switch ($table) {
            case 'customer_movimientos':
                $movimientos = $general ? self::where('company_id', Auth::user()->company_id)->find($id) : CustomerMovimiento::find($id);
                if (!$movimientos && !$general) {
                    return [
                        'code' => '404',
                        'msg' => 'No existe el movimiento para recalcular el asiento.'
                    ];
                }

                $transaction = $typeTransaction ?? ($movimientos ? TypeTransaction::where('company_id', Auth::user()->company_id)->find($movimientos->type_transaction_id) : null);
                if (!$transaction) {
                    return [
                        'code' => '201',
                        'msg' => 'No existe el tipo de transaccion para recalcular el asiento.'
                    ];
                }

                $fechaContable = $general ? date('Y-m-d') : $fecha;
                if ($general && ($transaction->name_corto !== 'EUS'
                    || !AsientosDetalle::where('asientos_header_id', $id)->where('company_id', Auth::user()->company_id)->where('debe_haber', true)->exists()
                    || !AsientosDetalle::where('asientos_header_id', $id)->where('company_id', Auth::user()->company_id)->where('debe_haber', false)->exists())) {
                    return ['code' => '204', 'msg' => 'El asiento general no tiene datos suficientes para recalcularse automaticamente. Complete las cuentas y valores en la revision manual.'];
                }
                break;
            case 'gastos':
                $transaction = TypeTransaction::where('company_id', Auth::user()->company_id)->where('name_corto', 'GAS')->first();
                $movimientos = Gastos::find($id);
                if (!$movimientos) {
                    return [
                        'code' => '404',
                        'msg' => 'No existe el gasto para recalcular el asiento.'
                    ];
                }

                if (!$transaction) {
                    return [
                        'code' => '201',
                        'msg' => 'No existe el tipo de transaccion GAS para recalcular el asiento.'
                    ];
                }

                $fechaGasto = $movimientos->fecha_emision ?: $movimientos->fecha_aprobacion;
                $fechaContable = date('Y-m-d', strtotime($fechaGasto));
                break;
        }
        if ($company && ($general ? $company->puedeContabilizar() : $company->puedeContabilizar($fechaContable))) {
            $idDiario = self::obtenerConceptoIdPorNombre('DIARIO');
            $idEgreso = self::obtenerConceptoIdPorNombre('EGRESO');
            if (!$idDiario || !$idEgreso) {
                $data = [
                    'code' => '201',
                    'msg' => 'No existe concepto DIARIO o EGRESO en la configuración'
                ];
                return $data;
            }
            $configRegla = !$general && $table === 'customer_movimientos' ? $movimientos->config_plan_regla_id : null;
            $queryHeader = ConfigPlanHeader::where('company_id', Auth::user()->company_id)->where('status', true);
            if ($configRegla) {
                // Cada retiro conserva la plantilla elegida al aprobar el depósito.
                $queryHeader->where('id', $configRegla);
            } else {
                $queryHeader->where('type_transaction_id', $transaction->id);
            }
            if (in_array($transaction->name_corto, ['EUS', 'ENC'], true)) {
                $queryHeader->where('concepto_id', $idEgreso);
            }
            if (!$general && $transaction->name_corto === 'ENC' && $queryHeader->count() > 1) {
                return ['code' => '204', 'msg' => 'Existe más de una configuración activa de egreso ENC.'];
            }
            $configHeader = $queryHeader->first();

            $configHeaderGeneral = ConfigPlanHeader::where('company_id', Auth::user()->company_id)
                ->where('type_transaction_id', $transaction->id)
                ->where('status', 1)
                ->where('concepto_id', $idDiario)
                ->first();


            if (!$configHeader || ($general && !$configHeaderGeneral)) {
                $data = [
                    'code' => '201',
                    'msg' => 'No existe configuracion del Plan de ese modulo'
                ];
                return $data;
            }
            if ($general) {
                $configHeader = $configHeaderGeneral;
            }

            $configDetalle = ConfigPlanDetalle::where('company_id', Auth::user()->company_id)
                ->where('config_plan_header_id', $configHeader->id)
                ->where('status', true)
                ->orderBy('debe_haber', 'DESC')
                ->get();

            
            if ($configDetalle->isEmpty()) {
                $data = [
                    'code' => '202',
                    'msg' => 'No existe debe y haber en la configuración'
                ];
                return $data;
            }
            if (empty($transaction->name_corto)) {
                return ['code' => '201', 'msg' => 'El tipo de transaccion no tiene codigo contable configurado.'];
            }
            if (!is_null($transaction->name_corto)) {
                switch ($table) {
                    case 'customer_movimientos':
                        //Cabecera de Asiento
                        $agruparPagoCredito = !$general
                            && in_array($transaction->name_corto, ['PC', 'PCA', 'PCI'])
                            && !empty($movimientos->credit_folder_details_id);

                        $movimientosPagoCreditoIds = collect();
                        if ($agruparPagoCredito) {
                            $movimientosPagoCreditoIds = CustomerMovimiento::where('company_id', Auth::user()->company_id)
                                ->where('credit_folder_details_id', $movimientos->credit_folder_details_id)
                                ->where('type_transaction_id', $movimientos->type_transaction_id)
                                ->where(function ($query) {
                                    $query->whereNull('status')
                                        ->orWhereNotIn('status', [false, 0, '0']);
                                })
                                ->orderBy('id')
                                ->pluck('id');

                            $movimientosRegistroPagoIds = RegistroFormasPago::where('company_id', Auth::user()->company_id)
                                ->where('letra_id', $movimientos->credit_folder_details_id)
                                ->whereIn('solicitado', [1, 3])
                                ->where(function ($query) {
                                    $query->whereNull('status')
                                        ->orWhereNotIn('status', [2, false, 0, '0']);
                                })
                                ->pluck('customer_movimientos_id')
                                ->filter()
                                ->unique()
                                ->values();

                            if ($movimientosRegistroPagoIds->isNotEmpty()) {
                                $movimientosPagoCreditoIds = $movimientosRegistroPagoIds;
                            }
                        }

                        $queryAsientoHeader = AsientosHeader::where('company_id', Auth::user()->company_id)
                            ->whereNull('adicional_ahorro')
                            ->where('status', true);

                        if ($agruparPagoCredito && $movimientosPagoCreditoIds->isNotEmpty()) {
                            $queryAsientoHeader->whereIn('customer_movimiento_id', $movimientosPagoCreditoIds);
                        } else {
                            $queryAsientoHeader->where('customer_movimiento_id', $id);
                        }

                        $existeAsientoHeader = $queryAsientoHeader->exists();

                        if ($general) {
                            $asientosHeader = self::where('company_id', Auth::user()->company_id)->findOrFail($id);
                        } elseif ($existeAsientoHeader) {
                            $queryAsientoHeader = AsientosHeader::where('company_id', Auth::user()->company_id)
                                ->whereNull('adicional_ahorro')
                                ->where('status', true);

                            if ($agruparPagoCredito && $movimientosPagoCreditoIds->isNotEmpty()) {
                                $queryAsientoHeader->whereIn('customer_movimiento_id', $movimientosPagoCreditoIds);
                            } else {
                                $queryAsientoHeader->where('customer_movimiento_id', $id);
                            }

                            $asientosHeader = $queryAsientoHeader->orderBy('id')->first();
                        } else {
                            $asientosHeader = new AsientosHeader();
                            $asientosHeader->company_id = Auth::user()->company_id;
                        }
                        $asientosHeader->manual = false;
                        $asientosHeader->fecha_contable = $general ? $asientosHeader->fecha_contable : $fechaContable . ' ' . $movimientos->hour_created;
                        $asientosHeader->fecha_creacion = date('Y-m-d H:i:s');
                        $asientosHeader->user_created = $general ? $asientosHeader->user_created : $movimientos->user_created_id;
                        $asientosHeader->concepto_id = $configHeader->concepto_id;
                        $asientosHeader->config_plan_header_id = $configHeader->id;
                        $asientosHeader->descripcion = 'ASIENTO AUTOMATICO';
                        $asientosHeader->customer_movimiento_id = $general ? null : ($agruparPagoCredito && $movimientosPagoCreditoIds->isNotEmpty() ? $movimientosPagoCreditoIds->first() : $id);
                        $asientosHeader->status = true;

                        // Validar si vienen de otra operacion
                        $asientosHeader->gasto_id = $movimientos->gastos_id ?? null;

                        $asientosHeader->save();

                        if ($agruparPagoCredito && $movimientosPagoCreditoIds->isNotEmpty()) {
                            $headersDuplicados = AsientosHeader::where('company_id', Auth::user()->company_id)
                                ->where('status', true)
                                ->whereIn('customer_movimiento_id', $movimientosPagoCreditoIds)
                                ->where('id', '!=', $asientosHeader->id)
                                ->get();

                            foreach ($headersDuplicados as $headerDuplicado) {
                                AsientosDetalle::where('company_id', Auth::user()->company_id)
                                    ->where('asientos_header_id', $headerDuplicado->id)
                                    ->delete();
                                $headerDuplicado->delete();
                            }
                        }
                        break;
                    case 'gastos':
                        //Cabecera de Asiento
                        $asientosHeader = self::diarioGasto($id)->first();
                        if (!$asientosHeader) {
                            $asientosHeader = new AsientosHeader();
                            $asientosHeader->company_id = Auth::user()->company_id;
                        }

                        $asientosHeader->manual = false;
                        $asientosHeader->fecha_contable = $fechaContable;
                        $asientosHeader->fecha_creacion = date('Y-m-d H:i:s');
                        $asientosHeader->user_created = $movimientos->user_aprueba_id;
                        $asientosHeader->concepto_id = $configHeader->concepto_id;
                        $asientosHeader->config_plan_header_id = $configHeader->id;
                        $asientosHeader->descripcion = 'ASIENTO AUTOMATICO';
                        $asientosHeader->gasto_id = $id;
                        $asientosHeader->status = true;
                        $asientosHeader->save();
                        break;
                }

                switch ($configRegla ? 'REGLA_AHORRO' : $transaction->name_corto) {
                    case 'REGLA_AHORRO':
                        $error = self::registrarImporteAhorro($asientosHeader, $movimientos, $configDetalle);
                        if ($error) return $error;
                        break;
                    case 'GAS': //GASTOS DE CAJA
                        AsientosDetalle::where('company_id', Auth::user()->company_id)->where('asientos_header_id', $asientosHeader->id)->delete();
                        foreach ($configDetalle as $key => $value) {
                            if ($value->debe_haber) {
                                $planes = GastosPlanCuentas::where('gasto_id', $id)->get();
                                foreach ($planes as $pla) {
                                    $asientosDetalle = new AsientosDetalle();
                                    $asientosDetalle->company_id = Auth::user()->company_id;
                                    $asientosDetalle->asientos_header_id = $asientosHeader->id;
                                    $asientosDetalle->plan_cuentas_id = $pla->plan_cuentas_id;
                                    $asientosDetalle->valor = $pla->valor;
                                    $asientosDetalle->sedes_centro_costos_id = AsientosHeader::buscarSedesCentroCostos($movimientos->user_aprueba_id);
                                    $asientosDetalle->debe_haber = $value->debe_haber;
                                    $asientosDetalle->fecha_contable = $fechaContable;
                                    $asientosDetalle->fecha_creacion = date('Y-m-d H:i:s');
                                    $asientosDetalle->user_created = $movimientos->user_aprueba_id;
                                    $asientosDetalle->observacion = 'ASIENTO AUTOMATICO';
                                    $asientosDetalle->status = true;
                                    $asientosDetalle->save();
                                }
                            } else {
                                $asientosDetalle = new AsientosDetalle();
                                $asientosDetalle->company_id = Auth::user()->company_id;
                                $asientosDetalle->asientos_header_id = $asientosHeader->id;
                                $asientosDetalle->plan_cuentas_id = $value->plan_cuentas_id;
                                $asientosDetalle->valor = $movimientos->valor;
                                $asientosDetalle->sedes_centro_costos_id = AsientosHeader::buscarSedesCentroCostos($movimientos->user_aprueba_id);
                                $asientosDetalle->debe_haber = $value->debe_haber;
                                $asientosDetalle->fecha_contable = $fechaContable;
                                $asientosDetalle->fecha_creacion = date('Y-m-d H:i:s');
                                $asientosDetalle->user_created = $movimientos->user_aprueba_id;
                                $asientosDetalle->observacion = 'ASIENTO AUTOMATICO';
                                $asientosDetalle->status = true;
                                $asientosDetalle->save();
                            }
                        }
                        // Recalcular FP
                        $fps = GastosFormaPagos::where('gasto_id', $id)->get();
                        foreach ($fps as $key => $fp) {
                            # code...
                        }
                        break;
                    case 'PPR': //PAGO PROVEEDORES
                        AsientosDetalle::where('company_id', Auth::user()->company_id)->where('asientos_header_id', $asientosHeader->id)->delete();
                        foreach ($configDetalle as $key => $value) {
                            $valorFinal = 0;
                            if ($value->tabla == "" || $value->tabla == null) {
                                $valorFinal = $movimientos->{$value->campo_foraneo};
                            }

                            if ($value->debe_haber) {
                                $asientosDetalle = new AsientosDetalle();
                                $asientosDetalle->company_id = Auth::user()->company_id;
                                $asientosDetalle->asientos_header_id = $asientosHeader->id;
                                $asientosDetalle->plan_cuentas_id = $value->plan_cuentas_id;
                                $asientosDetalle->valor = $valorFinal;
                                $asientosDetalle->sedes_centro_costos_id = AsientosHeader::buscarSedesCentroCostos($movimientos->user_created_id);
                                $asientosDetalle->debe_haber = $value->debe_haber;
                                $asientosDetalle->fecha_contable = $asientosHeader->fecha_contable;
                                $asientosDetalle->fecha_creacion = date('Y-m-d H:i:s');
                                $asientosDetalle->user_created = $movimientos->user_created_id;
                                $asientosDetalle->observacion = 'ASIENTO AUTOMATICO';
                                $asientosDetalle->status = true;
                                $asientosDetalle->save();
                            } else {
                                $asientosDetalle = new AsientosDetalle();
                                $asientosDetalle->company_id = Auth::user()->company_id;
                                $asientosDetalle->asientos_header_id = $asientosHeader->id;
                                $asientosDetalle->plan_cuentas_id = $value->plan_cuentas_id;
                                $asientosDetalle->valor = $valorFinal;
                                $asientosDetalle->sedes_centro_costos_id = AsientosHeader::buscarSedesCentroCostos($movimientos->user_created_id);
                                $asientosDetalle->debe_haber = $value->debe_haber;
                                $asientosDetalle->fecha_contable = $asientosHeader->fecha_contable;
                                $asientosDetalle->fecha_creacion = date('Y-m-d H:i:s');
                                $asientosDetalle->user_created = $movimientos->user_created_id;
                                $asientosDetalle->observacion = 'ASIENTO AUTOMATICO';
                                $asientosDetalle->status = true;
                                $asientosDetalle->save();
                            }
                        }
                        break;
                    case 'ENC':
                        $companyId = Auth::user()->company_id;
                        $prestamo = CreditFolderHeader::where('company_id', $companyId)
                            ->find($movimientos->credit_folder_header_id);
                        if (!$prestamo || $prestamo->tipo_pago !== 'MENSUAL' || $prestamo->cuotas_pagar <= 0) {
                            return ['code' => '204', 'msg' => 'ENC requiere un crédito mensual con plazo válido.'];
                        }
                        $dias = $prestamo->cuotas_pagar * 30;
                        $cuentas = PlanCuentas::deMovimiento($companyId)
                            ->whereIn('id', $configDetalle->pluck('plan_cuentas_id'))->get()->keyBy('id');
                        $debe = $configDetalle->filter(function ($detalle) use ($cuentas, $dias) {
                            $cuenta = $cuentas->get($detalle->plan_cuentas_id);
                            return $detalle->debe_haber && $cuenta && $cuenta->prestamo
                                && $cuenta->tiempo_inicio !== null && $dias >= $cuenta->tiempo_inicio
                                && ($cuenta->tiempo_fin === null || $dias <= $cuenta->tiempo_fin);
                        });
                        if ($debe->count() !== 1) {
                            return ['code' => '204', 'msg' => "Configure una única cuenta de cartera ENC para $dias días."];
                        }

                        if ($movimientos->banco_id) {
                            $banco = Bancos::where('company_id', $companyId)->where('status', true)
                                ->find($movimientos->banco_id);
                            $vinculadas = PlanCuentas::deMovimiento($companyId)->bancarias()
                                ->where('banco_id', $movimientos->banco_id)->pluck('id');
                            if (!$banco || $vinculadas->count() !== 1) {
                                return ['code' => '204', 'msg' => 'Revise en Bancos que el banco esté activo y tenga una única cuenta contable bancaria activa.'];
                            }
                            $haber = $configDetalle->where('debe_haber', 0)->where('plan_cuentas_id', $vinculadas->first());
                        } else {
                            $forma = FormasPago::find($prestamo->forma_pago_id);
                            if (!$forma || !$forma->credito_descargo_boveda) {
                                return ['code' => '204', 'msg' => 'Falta el banco del desembolso ENC.'];
                            }
                            $haber = $configDetalle->filter(function ($detalle) use ($cuentas) {
                                $cuenta = $cuentas->get($detalle->plan_cuentas_id);
                                return !$detalle->debe_haber && $cuenta && !$cuenta->banco_id
                                    && strpos($cuenta->codigo, '1.1.01.') === 0;
                            });
                        }
                        if ($haber->count() !== 1) {
                            return ['code' => '204', 'msg' => 'Configure un único Haber ENC para ' . ($movimientos->banco_id ? $banco->nombre : 'caja') . '.'];
                        }

                        $lineas = [];
                        foreach ([$debe->first(), $haber->first()] as $detalle) {
                            $valor = $movimientos->valor_movimiento;
                            if ($detalle->tabla) {
                                $cuota = CreditFolderDetail::find($movimientos->{$detalle->campo_foraneo});
                                $valor = $cuota ? $cuota->{$detalle->campo} : null;
                            }
                            if (!is_numeric($valor) || $valor <= 0 || round($valor, 2) !== round($movimientos->valor_movimiento, 2)) {
                                return ['code' => '204', 'msg' => 'El importe configurado en ENC no coincide con el desembolso.'];
                            }
                            $lineas[] = [
                                'company_id' => $companyId,
                                'asientos_header_id' => $asientosHeader->id,
                                'plan_cuentas_id' => $detalle->plan_cuentas_id,
                                'valor' => $valor,
                                'sedes_centro_costos_id' => self::buscarSedesCentroCostos($movimientos->user_created_id),
                                'debe_haber' => $detalle->debe_haber,
                                'fecha_contable' => $asientosHeader->fecha_contable,
                                'fecha_creacion' => date('Y-m-d H:i:s'),
                                'user_created' => $movimientos->user_created_id,
                                'observacion' => 'ASIENTO AUTOMATICO',
                                'status' => true,
                            ];
                        }
                        DB::transaction(function () use ($asientosHeader, $lineas) {
                            $asientosHeader->detalles()->delete();
                            foreach ($lineas as $linea) {
                                AsientosDetalle::create($linea);
                            }
                        });
                        break;
                    case 'PC': //PAGO CREDITOS
                    case 'PCA': //PAGO CREDITOS AUTOMATICO
                    case 'PCI': //PAGO CREDITOS INCOBRABLES
                        $cuotaPago = $movimientos->creditFolderDetails;
                        if (!$cuotaPago) {

                            return [
                                'code' => '204',
                                'msg' => 'No se genero el asiento: el pago de credito no tiene cuota asociada (credit_folder_details_id).'
                            ];
                        }

                        $prestamo = CreditFolderHeader::where('code', $cuotaPago->code_folder_header)->first();
                        if (!$prestamo) {

                            return [
                                'code' => '204',
                                'msg' => 'No se genero el asiento: no existe la cabecera del credito asociada a la cuota.'
                            ];
                        }

                        AsientosDetalle::where('company_id', Auth::user()->company_id)->where('asientos_header_id', $asientosHeader->id)->delete();
                        if (isset($prestamo->tipo_pago) && $prestamo->tipo_pago == "MENSUAL") {
                            $diasPrestamos = $prestamo->cuotas_pagar * 30;
                            $valorPagoContable = 0;
                            foreach ($configDetalle as $detallePago) {
                                if ($detallePago->debe_haber || empty($detallePago->tabla)) {
                                    continue;
                                }

                                $planPago = PlanCuentas::where('company_id', Auth::user()->company_id)->find($detallePago->plan_cuentas_id);
                                if (!$planPago) {
                                    continue;
                                }

                                $valorCampoPago = (float) ($cuotaPago->{$detallePago->campo} ?? 0);
                                if ($valorCampoPago <= 0) {
                                    continue;
                                }

                                if ($planPago->prestamo) {
                                    $rangoTiempoPago = false;
                                    if ($diasPrestamos >= $planPago->tiempo_inicio && $diasPrestamos <= $planPago->tiempo_fin) {
                                        $rangoTiempoPago = true;
                                    }

                                    if (!$rangoTiempoPago && is_null($planPago->tiempo_fin)) {
                                        if ($diasPrestamos >= $planPago->tiempo_inicio) {
                                            $rangoTiempoPago = true;
                                        }
                                    }

                                    if (!$rangoTiempoPago) {
                                        continue;
                                    }
                                }

                                $valorPagoContable += $valorCampoPago;
                            }

                            $formasPagoAceptadas = RegistroFormasPago::where('company_id', Auth::user()->company_id)
                                ->where('letra_id', $cuotaPago->id)
                                ->whereIn('solicitado', [1, 3])
                                ->where(function ($query) {
                                    $query->whereNull('status')
                                        ->orWhereNotIn('status', [2, false, 0, '0']);
                                })
                                ->get();

                            $totalRegistroFormas = (float) $formasPagoAceptadas->sum('valor');
                            $movimientosFormasPagoIds = $formasPagoAceptadas
                                ->pluck('customer_movimientos_id')
                                ->filter()
                                ->unique()
                                ->values();

                            $totalMovimientosLetra = (float) CustomerMovimiento::where('company_id', Auth::user()->company_id)
                                ->where('credit_folder_details_id', $cuotaPago->id)
                                ->where('type_transaction_id', $movimientos->type_transaction_id)
                                ->when($movimientosFormasPagoIds->isNotEmpty(), function ($query) use ($movimientosFormasPagoIds) {
                                    $query->whereIn('id', $movimientosFormasPagoIds);
                                })
                                ->where(function ($query) {
                                    $query->whereNull('status')
                                        ->orWhereNotIn('status', [false, 0, '0']);
                                })
                                ->sum('valor_movimiento');

                            if ($totalRegistroFormas > 0) {
                                $totalMovimientosLetra = $totalRegistroFormas;
                            }

                            if ($totalMovimientosLetra <= 0) {
                                $totalMovimientosLetra = $valorPagoContable > 0 ? $valorPagoContable : (float) $movimientos->valor_movimiento;
                            }

                            $baseProporcionPagoCredito = max($totalMovimientosLetra, $valorPagoContable);

                            $movimientosPagoCredito = CustomerMovimiento::where('company_id', Auth::user()->company_id)
                                ->where('credit_folder_details_id', $cuotaPago->id)
                                ->where('type_transaction_id', $movimientos->type_transaction_id)
                                ->when($movimientosFormasPagoIds->isNotEmpty(), function ($query) use ($movimientosFormasPagoIds) {
                                    $query->whereIn('id', $movimientosFormasPagoIds);
                                })
                                ->where(function ($query) {
                                    $query->whereNull('status')
                                        ->orWhereNotIn('status', [false, 0, '0']);
                                })
                                ->orderBy('id')
                                ->get();

                            if ($movimientosPagoCredito->isEmpty()) {
                                $movimientosPagoCredito = collect([$movimientos]);
                            }

                            foreach ($movimientosPagoCredito as $movimientoPagoCredito) {
                                $proporcionMovimiento = $baseProporcionPagoCredito > 0
                                    ? ((float) $movimientoPagoCredito->valor_movimiento / $baseProporcionPagoCredito)
                                    : 1;

                                foreach ($configDetalle as $key => $value) {
                                    if ($value->tabla == "" || $value->tabla == null) {
                                        $valorFinal = $valorPagoContable > 0
                                            ? round($valorPagoContable * $proporcionMovimiento, 2)
                                            : $movimientoPagoCredito->{$value->campo_foraneo};
                                    } else {
                                        $valorFinal = round(((float) ($cuotaPago->{$value->campo} ?? 0)) * $proporcionMovimiento, 2);
                                    }

                                    $planCuentas = PlanCuentas::where('company_id', Auth::user()->company_id)->find($value->plan_cuentas_id);
                                    if (!$planCuentas) {
                                        continue;
                                    }

                                    if ((float) $valorFinal <= 0) {
                                        continue;
                                    }

                                    $esCuentaMovimiento = self::esCuentaCaja($planCuentas) || self::esCuentaBanco($planCuentas);

                                    if ($planCuentas->prestamo && !$esCuentaMovimiento) {
                                        //Buscar Plan
                                        $rangoTiempo = false;
                                        if ($diasPrestamos >= $planCuentas->tiempo_inicio && $diasPrestamos <= $planCuentas->tiempo_fin) {
                                            $rangoTiempo = true;
                                        }

                                        if (!$rangoTiempo && is_null($planCuentas->tiempo_fin)) {
                                            if ($diasPrestamos >= $planCuentas->tiempo_inicio) {
                                                $rangoTiempo = true;
                                            }
                                        }

                                        if ($rangoTiempo) {
                                            $asientosDetalle = new AsientosDetalle();
                                            $asientosDetalle->company_id = Auth::user()->company_id;
                                            $asientosDetalle->asientos_header_id = $asientosHeader->id;
                                            $asientosDetalle->plan_cuentas_id = $value->plan_cuentas_id;
                                            $asientosDetalle->valor = $valorFinal;
                                            $asientosDetalle->sedes_centro_costos_id = AsientosHeader::buscarSedesCentroCostos($movimientoPagoCredito->user_created_id);
                                            $asientosDetalle->debe_haber = $value->debe_haber;
                                            $asientosDetalle->fecha_contable = $movimientoPagoCredito->date_created . ' ' . $movimientoPagoCredito->hour_created;
                                            $asientosDetalle->fecha_creacion = date('Y-m-d H:i:s');
                                            $asientosDetalle->user_created = $movimientoPagoCredito->user_created_id;
                                            $asientosDetalle->observacion = 'ASIENTO AUTOMATICO';
                                            $asientosDetalle->status = true;
                                            $asientosDetalle->save();
                                        }
                                    } else {
                                        $usaBanco = FormasPago::esTransferenciaDelMovimiento($movimientoPagoCredito);
                                        $movimientoBancoId = $usaBanco ? ($movimientoPagoCredito->banco_id ?? null) : null;

                                        if (!$usaBanco && self::esCuentaBanco($planCuentas)) {
                                            continue;
                                        }

                                        if ($usaBanco && self::esCuentaCaja($planCuentas)) {
                                            continue;
                                        }

                                        if ($usaBanco && $planCuentas->banco_id !== null && (int) $movimientoBancoId !== (int) $planCuentas->banco_id) {
                                            continue;
                                        }

                                        $asientosDetalle = new AsientosDetalle();
                                        $asientosDetalle->company_id = Auth::user()->company_id;
                                        $asientosDetalle->asientos_header_id = $asientosHeader->id;
                                        $asientosDetalle->plan_cuentas_id = $value->plan_cuentas_id;
                                        $asientosDetalle->valor = $valorFinal;
                                        $asientosDetalle->sedes_centro_costos_id = AsientosHeader::buscarSedesCentroCostos($movimientoPagoCredito->user_created_id);
                                        $asientosDetalle->debe_haber = $value->debe_haber;
                                        $asientosDetalle->fecha_contable = $movimientoPagoCredito->date_created . ' ' . $movimientoPagoCredito->hour_created;
                                        $asientosDetalle->fecha_creacion = date('Y-m-d H:i:s');
                                        $asientosDetalle->user_created = $movimientoPagoCredito->user_created_id;
                                        $asientosDetalle->observacion = 'ASIENTO AUTOMATICO';
                                        $asientosDetalle->status = true;
                                        $asientosDetalle->save();
                                    }
                                }
                            }
                        }
                        if (!isset($prestamo->tipo_pago) || $prestamo->tipo_pago != "MENSUAL") {

                            return [
                                'code' => '204',
                                'msg' => 'No se genero el asiento: el credito no tiene tipo de pago MENSUAL configurado.'
                            ];
                        }

                        break;

                    case 'EUS': //ENTREGA UTILIDADES A SOCIOS
                        $companyId = Auth::user()->company_id;
                        $asientosHeaderId = $asientosHeader->id;
                        $detalleHABER_historico = AsientosDetalle::where('company_id', $companyId)
                            ->where('asientos_header_id', $asientosHeaderId)
                            ->where('debe_haber', false)
                            ->first();
                        $planCuentasIdHABER = null;
                        if ($detalleHABER_historico) {
                            $planCuentasIdHABER = $detalleHABER_historico->plan_cuentas_id;
                        } else {
                            $utilidadConfig = Utilidad::where('company_id', $companyId)->first();
                            $planCuentasIdHABER = $utilidadConfig->cuenta_pasivo_id ?? null;
                        }
                        if (is_null($planCuentasIdHABER)) {
                            Log::error("EUS Recalcular Asientos fallo para AsientoHeader ID {$asientosHeaderId}: HABER cuenta no pudo ser determinada.");
                            $data = [
                                'code' => '500',
                                'msg' => 'Error al recalcular EUS: No se pudo determinar la cuenta del HABER.'
                            ];
                            return $data;
                        }
                        $detalleDEBE_historico = AsientosDetalle::where('company_id', $companyId)
                            ->where('asientos_header_id', $asientosHeaderId)
                            ->where('debe_haber', true)
                            ->first();
                        if ($detalleDEBE_historico) {
                            $planCuentasIdDEBE = $detalleDEBE_historico->plan_cuentas_id;
                        } else {
                            $detalleDEBEConfig = ConfigPlanDetalle::where('config_plan_header_id', $configHeader->id)
                                ->where('debe_haber', true)
                                ->where('status', 1)
                                ->first();
                            if (!$detalleDEBEConfig) {
                                Log::error("EUS Recalcular Asientos fallo no Se pudo determinar la cuenta del DEBE.");
                                $data = [
                                    'code' => '500',
                                    'msg' => 'Error al recalcular EUS: No se pudo determinar la cuenta del DEBE.'
                                ];
                                return $data;
                            }
                            $planCuentasIdDEBE = $detalleDEBEConfig->plan_cuentas_id;
                        }
                        AsientosDetalle::where('company_id', $companyId)->where('asientos_header_id', $asientosHeader->id)->delete();
                        // Crear el AsientosDetalle para el DEBE
                        $asientosDetalleDEBE = new AsientosDetalle();
                        $asientosDetalleDEBE->company_id = $companyId;
                        $asientosDetalleDEBE->asientos_header_id = $asientosHeader->id;
                        $asientosDetalleDEBE->plan_cuentas_id = $planCuentasIdDEBE;
                        $asientosDetalleDEBE->valor = $general ? $detalleDEBE_historico->valor : $movimientos->valor_movimiento;
                        $asientosDetalleDEBE->sedes_centro_costos_id = $general ? $detalleDEBE_historico->sedes_centro_costos_id : self::buscarSedesCentroCostos($movimientos->user_created_id);
                        $asientosDetalleDEBE->debe_haber = true;
                        $asientosDetalleDEBE->fecha_contable = $general ? $detalleDEBE_historico->fecha_contable : $movimientos->created_at;
                        $asientosDetalleDEBE->fecha_creacion = date('Y-m-d H:i:s');
                        $asientosDetalleDEBE->user_created = $general ? $detalleDEBE_historico->user_created : $movimientos->user_created_id;
                        $asientosDetalleDEBE->observacion = 'ASIENTO AUTOMATICO';
                        $asientosDetalleDEBE->status = true;
                        $asientosDetalleDEBE->save();
                        // Crear el AsientosDetalle para el HABER
                        $asientosDetalleHABER = new AsientosDetalle();
                        $asientosDetalleHABER->company_id = $companyId;
                        $asientosDetalleHABER->asientos_header_id = $asientosHeader->id;
                        $asientosDetalleHABER->plan_cuentas_id = $planCuentasIdHABER;
                        $asientosDetalleHABER->valor = $general ? $detalleHABER_historico->valor : $movimientos->valor_movimiento;
                        $asientosDetalleHABER->sedes_centro_costos_id = $general ? $detalleHABER_historico->sedes_centro_costos_id : self::buscarSedesCentroCostos($movimientos->user_created_id);
                        $asientosDetalleHABER->debe_haber = false;
                        $asientosDetalleHABER->fecha_contable = $general ? $detalleHABER_historico->fecha_contable : $movimientos->created_at;
                        $asientosDetalleHABER->fecha_creacion = date('Y-m-d H:i:s');
                        $asientosDetalleHABER->user_created = $general ? $detalleHABER_historico->user_created : $movimientos->user_created_id;
                        $asientosDetalleHABER->observacion = 'ASIENTO AUTOMATICO';
                        $asientosDetalleHABER->status = true;
                        $asientosDetalleHABER->save();

                        break;

                    default:
                        AsientosDetalle::where('company_id', Auth::user()->company_id)->where('asientos_header_id', $asientosHeader->id)->delete();
                        $detalleHaberNotaDebitoId = null;

                        if ($transaction->name_corto === 'DND') {
                            $detallesHaberNotaDebito = $configDetalle->filter(function ($detalle) {
                                if ($detalle->debe_haber) {
                                    return false;
                                }

                                $planCuentas = PlanCuentas::where('company_id', Auth::user()->company_id)->find($detalle->plan_cuentas_id);

                                return $planCuentas
                                    && !self::esCuentaCaja($planCuentas)
                                    && !self::esCuentaBanco($planCuentas);
                            });

                            if ($detallesHaberNotaDebito->count() !== 1) {

                                return [
                                    'code' => '204',
                                    'msg' => 'No se genero el asiento: la Nota Debito debe tener una sola cuenta HABER propia configurada en DND, diferente a Caja y Bancos.'
                                ];
                            }

                            $detalleHaberNotaDebitoId = $detallesHaberNotaDebito->first()->id;
                        }

                        foreach ($configDetalle as $key => $value) {
                            if ($value->tabla == "" || $value->tabla == null) {
                                $valorFinal = $movimientos->{$value->campo_foraneo};
                            } else {
                                $idPago = (int) $movimientos->{$value->campo_foraneo};
                                $cuota = CreditFolderDetail::find($idPago);
                                if (!$cuota) {
                                    return ['code' => '204', 'msg' => 'La configuracion contable referencia una cuota inexistente.'];
                                }
                                $valorFinal = $cuota->{$value->campo};
                            }
                            if (is_null($valorFinal)) {
                                return ['code' => '204', 'msg' => 'La configuracion contable referencia un campo sin valor: ' . $value->campo_foraneo];
                            }

                            $planCuentas = PlanCuentas::where('company_id', Auth::user()->company_id)->find($value->plan_cuentas_id);
                            if (!$planCuentas) {
                                continue;
                            }

                            if ($transaction->name_corto === 'DND' && !$value->debe_haber && $value->id !== $detalleHaberNotaDebitoId) {
                                continue;
                            }

                            // Los ingresos anteriores pueden guardar el banco vacío o en cero.
                            $movimientoBancoId = $movimientos->banco_id ?: null;
                            if ($planCuentas->banco_id !== null && (int) $movimientoBancoId !== (int) $planCuentas->banco_id) {
                                continue;
                            }

                            if (self::esCuentaCaja($planCuentas) && $movimientoBancoId !== null) {
                                continue;
                            }

                            $asientosDetalle = new AsientosDetalle();
                            $asientosDetalle->company_id = Auth::user()->company_id;
                            $asientosDetalle->asientos_header_id = $asientosHeader->id;
                            $asientosDetalle->plan_cuentas_id = $value->plan_cuentas_id;
                            $asientosDetalle->valor = $valorFinal;
                            $asientosDetalle->sedes_centro_costos_id = AsientosHeader::buscarSedesCentroCostos($movimientos->user_created_id);
                            $asientosDetalle->debe_haber = $value->debe_haber;
                            $asientosDetalle->fecha_contable = $movimientos->date_created . ' ' . $movimientos->hour_created;
                            $asientosDetalle->fecha_creacion = date('Y-m-d H:i:s');
                            $asientosDetalle->user_created = $movimientos->user_created_id;
                            $asientosDetalle->observacion = 'ASIENTO AUTOMATICO';
                            $asientosDetalle->status = true;
                            $asientosDetalle->save();
                        }
                        break;
                }
            }

            if (isset($asientosHeader) && self::tieneCuentasInvalidas($configDetalle)) {
                return self::advertirRevision($asientosHeader, 'La configuracion contable referencia cuentas inexistentes o de otra empresa.');
            }
            if (isset($asientosHeader) && !self::estaCuadrado($asientosHeader->id)) {
                return self::advertirDescuadre($asientosHeader);
            }

            $data = [
                'code' => '200',
                'msg' => 'Asiento recalculado exitosamente'
            ];
        }
        return $data;
    }

    public static function recalcularAsientosBovedas($id)
    {
        $origen = DescargoBovedasHeader::where('company_id', Auth::user()->company_id)->find($id);
        if (!$origen) {
            return ['code' => '404', 'msg' => 'No existe el descargo de boveda para generar el asiento.'];
        }
        // EVC conserva el descargo operativo sin generar asiento ni pendiente.
        if (OperacionesDescargoBovedas::whereKey($origen->operaciones_descargo_bovedas_id)
            ->where('nombre_corto', 'EVC')->exists()) {
            // Para reactivar el asiento en efectivo, quitar el retorno y descomentar el bloque.
            return ['code' => '204', 'msg' => 'La entrega de valores de crédito no genera asiento de bóveda.'];
            /*
            $formaId = CreditFolderHeader::where('company_id', $origen->company_id)
                ->whereKey($origen->credit_folder_header_id)->value('forma_pago_id');
            if (!$formaId || !FormasPago::whereKey($formaId)->where('credito_descargo_boveda', 1)->exists()) {
                return ['code' => '204', 'msg' => 'El asiento de entrega de valores solo aplica a desembolsos en efectivo.'];
            }
            */
        }
        $resultado = self::recalcularAsientosBovedasConfigurados($id);
        if (in_array($resultado['code'] ?? null, ['201', '202'], true)) {
            return self::crearAsientoPendiente($id, 'descargo_bovedas_header', $resultado['msg']);
        }
        return $resultado;
    }

    private static function recalcularAsientosBovedasConfigurados($id)
    {
        $data = [];
        $descargo = DescargoBovedasHeader::find($id);
        if (!$descargo) {
            return [
                'code' => '404',
                'msg' => 'No existe el descargo de boveda para recalcular el asiento.'
            ];
        }

        if ($descargo->estado !== 'FINALIZADO' || in_array($descargo->status, [false, 0, '0'], true)) {
            return [
                'code' => '204',
                'msg' => 'No se genera asiento para descargos de boveda no finalizados.'
            ];
        }

        $configHeaderExist = ConfigPlanHeader::where('company_id', Auth::user()->company_id)
            ->where('operaciones_descargo_bovedas_id', $descargo->operaciones_descargo_bovedas_id)
            ->where('status', true)
            ->exists();

        if (!$configHeaderExist) {
            $data = [
                'code' => '201',
                'msg' => 'No existe configuracion del Plan de ese modulo'
            ];
            return $data;
        }
        $configHeader = ConfigPlanHeader::where('company_id', Auth::user()->company_id)
            ->where('operaciones_descargo_bovedas_id', $descargo->operaciones_descargo_bovedas_id)
            ->where('status', true)
            ->first();

        $configDetalleExist = ConfigPlanDetalle::where('company_id', Auth::user()->company_id)
            ->where('config_plan_header_id', $configHeader->id)
            ->where('status', true)
            ->exists();

        if (!$configDetalleExist) {
            $data = [
                'code' => '202',
                'msg' => 'No existe debe y haber en la configuración'
            ];
            return $data;
        }

        $configDetalle = ConfigPlanDetalle::where('company_id', Auth::user()->company_id)
            ->where('config_plan_header_id', $configHeader->id)
            ->where('status', true)
            ->orderBy('debe_haber', 'DESC')
            ->get();

        $existeAsientoHeader = AsientosHeader::where('company_id', Auth::user()->company_id)
            ->where('status', true)
            ->where('descargo_bovedas_header_id', $id)
            ->exists();
        if ($existeAsientoHeader) {
            $asientosHeader = AsientosHeader::where('company_id', Auth::user()->company_id)
                ->where('status', true)
                ->where('descargo_bovedas_header_id', $id)
                ->first();
        } else {
            $asientosHeader = new AsientosHeader();
            $asientosHeader->company_id = Auth::user()->company_id;
        }

        $asientosHeader->manual = false;
        $asientosHeader->fecha_contable = $descargo->fechaParaAsiento();
        $asientosHeader->fecha_creacion = date('Y-m-d H:i:s');
        $asientosHeader->user_created = Auth::user()->id;
        $asientosHeader->concepto_id = $configHeader->concepto_id;
        $asientosHeader->config_plan_header_id = $configHeader->id;
        $asientosHeader->descripcion = 'ASIENTO AUTOMATICO';
        $asientosHeader->descargo_bovedas_header_id = $id;
        $asientosHeader->status = true;
        $asientosHeader->save();
        //vaciar detalle
        AsientosDetalle::where('company_id', Auth::user()->company_id)->where('asientos_header_id', $asientosHeader->id)->delete();
        foreach ($configDetalle as $key => $value) {
            $valor = $descargo->{$value->campo_foraneo};
            $planCuentas = PlanCuentas::where('company_id', Auth::user()->company_id)->find($value->plan_cuentas_id);
            if (!$planCuentas) {
                continue;
            }

            if ($planCuentas->banco_id !== null && (int) $descargo->bancos_id !== (int) $planCuentas->banco_id) {
                continue;
            }

            $asientosDetalle = new AsientosDetalle();
            $asientosDetalle->company_id = Auth::user()->company_id;
            $asientosDetalle->asientos_header_id = $asientosHeader->id;
            $asientosDetalle->plan_cuentas_id = $value->plan_cuentas_id;
            $asientosDetalle->valor = $valor;
            $asientosDetalle->sedes_centro_costos_id = AsientosHeader::buscarSedesCentroCostos(Auth::user()->id);
            $asientosDetalle->debe_haber = $value->debe_haber;
            $asientosDetalle->fecha_contable = $descargo->fechaParaAsiento();
            $asientosDetalle->fecha_creacion = date('Y-m-d H:i:s');
            $asientosDetalle->user_created = Auth::user()->id;
            $asientosDetalle->observacion = 'ASIENTO AUTOMATICO';
            $asientosDetalle->status = true;
            $asientosDetalle->save();
        }

        if (self::tieneCuentasInvalidas($configDetalle)) {
            return self::advertirRevision($asientosHeader, 'La configuracion de bovedas referencia cuentas inexistentes o de otra empresa.');
        }
        if (!self::estaCuadrado($asientosHeader->id)) {
            return self::advertirDescuadre($asientosHeader);
        }

        $data = [
            'code' => '200',
            'msg' => 'Asiento recalculado exitosamente'
        ];
        return $data;
    }

    public static function borrarAsientos($id, $table = 'customer_movimientos')
    {
        $company = Company::find(Auth::user()->company_id);
        switch ($table) {
            case 'customer_movimientos':
                $cabeceras = self::where('company_id', Auth::user()->company_id)->where('customer_movimiento_id', $id)->get();
                foreach ($cabeceras as $cabecera) {
                    if ($company && $company->puedeContabilizar($cabecera->fecha_contable)) {
                        $cabecera->detalles()->delete();
                        $cabecera->delete();
                    }
                }
                return true;
                break;
            case 'gastos':
                $asientosHeader = self::diarioGasto($id)->first();
                break;
        }

        if ($asientosHeader !== null) {
            $fechaContable = date('Y-m-d', strtotime($asientosHeader->fecha_contable));
            if ($asientosHeader !== null && $company && $company->puedeContabilizar($fechaContable)) {
                AsientosDetalle::where('company_id', Auth::user()->company_id)->where('asientos_header_id', $asientosHeader->id)->delete();
                $asientosHeader->delete();
            }
        }

        return true;
    }

    public static function buscarSedesCentroCostos($userId = null)
    {
        $sedeCentroCostoId = null;
        if ($userId !== null) {
            $user = User::find($userId);
            if (isset($user->sede_id)) {
                $sedeCentroCostoId = SedesCentroCostos::where('sede_id', $user->sede_id)->value('id');
            }
        }
        return $sedeCentroCostoId;
    }

    public function getPendienteContableAttribute()
    {
        return (!$this->manual || $this->detalle_borrador)
            && strpos((string) $this->descripcion, '[PENDIENTE CONTABLE] ') === 0;
    }

    public static function descripcionManual($descripcion)
    {
        if (strpos((string) $descripcion, '[PENDIENTE CONTABLE] ') !== 0) {
            return $descripcion;
        }

        return explode(' | ', $descripcion, 2)[1] ?? substr($descripcion, strlen('[PENDIENTE CONTABLE] '));
    }

    private static function tieneCuentasInvalidas($detalles)
    {
        $ids = $detalles->pluck('plan_cuentas_id')->unique();
        return PlanCuentas::where('company_id', Auth::user()->company_id)
            ->whereIn('id', $ids)->count() !== $ids->count();
    }

    public static function crearAsientoPendiente($id, $table, $motivo, $general = false, $fecha = null)
    {
        $companyId = Auth::user()->company_id;
        if ($general) {
            $asiento = self::where('company_id', $companyId)->findOrFail($id);
        } else {
            $modelos = ['customer_movimientos' => CustomerMovimiento::class,
                'gastos' => Gastos::class, 'descargo_bovedas_header' => DescargoBovedasHeader::class];
            $campos = ['customer_movimientos' => 'customer_movimiento_id',
                'gastos' => 'gasto_id', 'descargo_bovedas_header' => 'descargo_bovedas_header_id'];
            $origen = $modelos[$table]::where('company_id', $companyId)->findOrFail($id);
            $query = self::whereNull('adicional_ahorro');
            if ($table === 'gastos') {
                $query->whereNull('customer_movimiento_id');
            }
            $asiento = $query->firstOrNew(['company_id' => $companyId, $campos[$table] => $id, 'status' => true]);
            if (!$asiento->exists) {
                $asiento->manual = false;
                $asiento->fecha_contable = $table === 'customer_movimientos'
                    ? ($fecha ?: $origen->date_created) . ' ' . $origen->hour_created
                    : ($table === 'gastos' ? ($origen->fecha_emision ?: $origen->fecha_aprobacion) : $origen->fechaParaAsiento());
                $asiento->fecha_creacion = date('Y-m-d H:i:s');
                $asiento->user_created = Auth::user()->id;
                $asiento->descripcion = 'ASIENTO AUTOMATICO';
            }
        }
        return self::advertirRevision($asiento, $motivo);
    }

    public static function advertirRevision($asiento, $motivo)
    {
        $descripcion = $asiento->pendiente_contable
            ? substr($asiento->descripcion, strrpos($asiento->descripcion, ' | ') + 3)
            : $asiento->descripcion;
        $descripcion = mb_substr((string) $descripcion, 0, 180);
        $espacioMotivo = 255 - mb_strlen('[PENDIENTE CONTABLE]  | ') - mb_strlen($descripcion);
        $asiento->descripcion = '[PENDIENTE CONTABLE] ' . mb_substr($motivo, 0, $espacioMotivo) . ' | ' . $descripcion;
        $asiento->save();
        $mensaje = 'El asiento #' . $asiento->id . ' quedo pendiente de revision. ' . $motivo
            . ' La transaccion puede completarse. Revise la configuracion y recalcule el asiento.';
        return self::registrarAdvertencia($asiento, $mensaje);
    }

    public static function advertirDescuadre($asiento)
    {
        $totales = self::totales($asiento->id);
        $mensaje = 'El asiento #' . $asiento->id . ' se guardo descuadrado. Debe: '
            . number_format($totales['debe'], 2, '.', '') . ' Haber: '
            . number_format($totales['haber'], 2, '.', '') . ' Diferencia: '
            . number_format(abs($totales['debe'] - $totales['haber']), 2, '.', '')
            . '. La transaccion puede completarse. Revise el asiento y la configuracion contable.';

        return self::registrarAdvertencia($asiento, $mensaje);
    }

    private static function registrarAdvertencia($asiento, $mensaje)
    {
        // Una sola advertencia por asiento, aunque se recalcule varias veces en la solicitud.
        $advertencias = request()->attributes->get('asientos_descuadrados', []);
        $advertencias[$asiento->id] = $mensaje;
        request()->attributes->set('asientos_descuadrados', $advertencias);

        return ['code' => '200', 'warning' => true, 'asiento_id' => $asiento->id, 'msg' => $mensaje];
    }

    public static function totales($asientosHeaderId)
    {
        $totales = AsientosDetalle::select(
            DB::raw("SUM(CASE WHEN debe_haber = 1 THEN valor ELSE 0 END) as debe"),
            DB::raw("SUM(CASE WHEN debe_haber = 0 THEN valor ELSE 0 END) as haber")
        )
            ->where('company_id', Auth::user()->company_id)
            ->where('asientos_header_id', $asientosHeaderId)
            ->where('status', true)
            ->first();

        return [
            'debe' => round((float) ($totales->debe ?? 0), 2),
            'haber' => round((float) ($totales->haber ?? 0), 2),
        ];
    }

    public static function estaCuadrado($asientosHeaderId)
    {
        $totales = self::totales($asientosHeaderId);
        return number_format($totales['debe'], 2, '.', '') === number_format($totales['haber'], 2, '.', '')
            && $totales['debe'] > 0;
    }

    private static function obtenerConceptoIdPorNombre($nombre)
    {
        $concepto = Conceptos::where('company_id', Auth::user()->company_id)
            ->where('nombre', $nombre)
            ->first();

        return $concepto ? $concepto->id : null;
    }

    private static function esCuentaCaja($planCuentas)
    {
        return $planCuentas && strpos((string) $planCuentas->codigo, '1.1.01') === 0;
    }

    private static function esCuentaBanco($planCuentas)
    {
        return $planCuentas && strpos((string) $planCuentas->codigo, '1.1.03') === 0;
    }

}
