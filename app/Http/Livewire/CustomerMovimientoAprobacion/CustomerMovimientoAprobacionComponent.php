<?php

namespace App\Http\Livewire\CustomerMovimientoAprobacion;

use App\Http\Controllers\Base\BaseController;
use App\Http\Controllers\Customer\CustomerHistorialController;
use App\Models\Bancos;
use App\Models\AsientosHeader;
use App\Models\TipoAhorros;
use App\Models\TransaccionesCuentas;
use App\Models\Bovedas;
use App\Models\Customer;
use App\Models\CustomerHistorial;
use App\Models\CustomerMovimiento;
use App\Models\CustomerMovimientoSolicitud;
use App\Models\CustomerTipoAhorros;
use App\Models\DescargoBovedasHeader;
use App\Models\FormasPago;
use App\Models\OperacionesDescargoBovedas;
use App\Models\TipoAhorrosDetalle;
use App\Models\TypeTransaction;
use App\Models\WhaEnvios;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerMovimientoAprobacionComponent extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';
    public $estadoFiltro = 'PENDIENTE';
    public $id_seleccionado = 0;

    public function updated($property)
    {
        if (in_array($property, ['search', 'estadoFiltro'], true)) {
            $this->resetPage();
        }
    }

    private function solicitudEmpresa($id, $lock = false)
    {
        $query = CustomerMovimientoSolicitud::where('company_id', Auth::user()->company_id);
        if ($lock) {
            $query->lockForUpdate();
        }
        return $query->findOrFail($id);
    }

    private function validarPendiente($solicitud)
    {
        if ($solicitud->estado !== 'PENDIENTE') {
            throw ValidationException::withMessages(['solicitud' => 'Esta solicitud ya fue procesada. Actualiza la lista.']);
        }
    }
    public $valor = 0;
    public $observacion = '';
    public $path = '';
    public $fecha_creacion = '';
    public $user_nombres = '';
    public $detalleSolicitud = [];
    public $search = '';
    public $razon_rechazo = '';
    public $movimiento = '';
    public $banco = '';
    public $numero_cuenta = '';
    public $observacionTransferencia = '';
    public $comprobante = '';
    public $numero_deposito = '';
    public $cuenta_selec = '';


    public function abrirModal($id)
    {
        $this->id_seleccionado = $id;
        $this->limpiarFormulario();
        if ($this->id_seleccionado !== 0) {
            $solocitud = $this->solicitudEmpresa($this->id_seleccionado);
            $this->detalleSolicitud = $this->datosRevision($solocitud);
            $this->valor = $solocitud->valor;
            $this->observacion = $solocitud->observacion;
            $this->path = $solocitud->path;
            $this->fecha_creacion = $solocitud->fecha_creacion;
            $this->user_nombres = trim(optional($solocitud->user)->firstname . ' ' . optional($solocitud->user)->lastname);
            if ($solocitud->banco_id != null && $solocitud->banco_id != 0 && $solocitud->banco_id != '') {
                $banco = Bancos::where('company_id', Auth::user()->company_id)->find($solocitud->banco_id);
                $this->banco = optional($banco)->nombre ?? '';
                $this->numero_cuenta = optional($banco)->numero_cuenta ?? '';
            } else {
                $this->banco = "";
                $this->numero_cuenta = "";
            }

            $this->observacionTransferencia = $solocitud->observacion;
            $this->comprobante = $solocitud->comprobante;
            $this->numero_deposito = $solocitud->numero_deposito;
        }
    }

    private function datosRevision(CustomerMovimientoSolicitud $solicitud): array
    {
        $empresa = Auth::user()->company_id;
        $cliente = Customer::where('company_id', $empresa)->find($solicitud->customer_id);
        $cuenta = $solicitud->cuenta()->where('company_id', $empresa)
            ->where('customer_id', $solicitud->customer_id)->first();
        $tipo = $cuenta ? $cuenta->tipoAhorros()->where('company_id', $empresa)->first() : null;
        $registro = $solicitud->estado === 'APROBADO' ? json_decode((string) $solicitud->reglas_aprobacion, true) : null;
        $rechazada = $solicitud->estado === 'RECHAZADO';
        $usuarioId = $rechazada ? $solicitud->user_rechazado : ($registro['usuario_id'] ?? null);
        $revisor = $usuarioId ? \App\User::where('company_id', $empresa)->find($usuarioId) : null;

        return [
            'cliente' => $cliente ? trim($cliente->nombres . ' ' . $cliente->apellidos) : '',
            'documento' => $cliente->numero_documento ?? '',
            'tipo' => $tipo->name ?? '',
            'cuenta' => $cuenta->codigo ?? '',
            'estado' => $solicitud->estado,
            'forma' => trim((string) optional(FormasPago::find($solicitud->forma_pago_id))->nombre),
            'revisor' => $revisor ? trim($revisor->firstname . ' ' . $revisor->lastname) : '',
            'fecha_revision' => $rechazada ? $solicitud->fecha_rechazado : ($registro['fecha'] ?? null),
            'motivo' => $rechazada ? $solicitud->razon_rechazado : null,
            'reglas' => $registro['reglas'] ?? [],
        ];
    }

    private function limpiarFormulario()
    {
        $this->detalleSolicitud = [];
        $this->valor = 0;
        $this->reset(['observacion', 'path', 'fecha_creacion', 'user_nombres', 'razon_rechazo', 'banco', 'numero_cuenta', 'observacionTransferencia', 'comprobante', 'numero_deposito']);
        $this->resetErrorBag();
        $this->resetValidation();
    }

    private function reglasDeposito($solicitud, $cuenta, $lock = false)
    {
        $empresa = $solicitud->company_id;
        $tipo = TipoAhorros::where('company_id', $empresa)->findOrFail($cuenta->tipo_ahorros_id);
        if (!$tipo->cuenta_transaccional) return [];
        if ($solicitud->type_transaction_id && !TypeTransaction::where('company_id', $empresa)
            ->where('action', 'S')->find($solicitud->type_transaction_id)) return [];

        $query = TransaccionesCuentas::where('tipo_ahorro_id', $tipo->id)->orderBy('id');
        if ($lock) $query->lockForUpdate();
        $reglas = [];
        foreach ($query->get() as $regla) {
            $multa = $regla->valor_multa > 0;
            $valor = $multa ? $regla->valor_multa : $regla->valor_recaudacion;
            $porcentaje = $multa ? $regla->porcentaje_multa : $regla->porcentaje_recaudacion;
            // Para porcentajes, la división por 100 se cancela al convertir a centavos.
            $centavos = (int) round($porcentaje ? $solicitud->valor * $valor : $valor * 100);
            if ($centavos <= 0) continue;
            $reglas[] = [
                'id' => $regla->id, 'concepto' => $regla->concepto, 'multa' => $multa,
                'valor' => number_format($centavos / 100, 2, '.', ''),
                'configuracion' => $regla->config_plan_header_id, 'banco' => $regla->banco_id,
            ];
        }
        return $reglas;
    }

    private function firmaReglas($solicitud, $reglas)
    {
        return hash_hmac('sha256', json_encode([Auth::id(), $solicitud->id, $solicitud->customer_tipo_ahorro_id,
            $solicitud->valor, $reglas]), config('app.key'));
    }

    public function prepararAprobacion($id)
    {
        $this->resetErrorBag();
        $solicitud = $this->solicitudEmpresa($id);
        $this->validarPendiente($solicitud);
        $cuenta = CustomerTipoAhorros::where('company_id', $solicitud->company_id)
            ->where('customer_id', $solicitud->customer_id)->findOrFail($solicitud->customer_tipo_ahorro_id);
        $reglas = $this->reglasDeposito($solicitud, $cuenta);
        $cliente = Customer::where('company_id', $solicitud->company_id)->findOrFail($solicitud->customer_id);
        $this->dispatchBrowserEvent('confirmar-deposito', [
            'id' => $solicitud->id, 'componente' => $this->id,
            'cliente' => $cliente->nombres . ' ' . $cliente->apellidos,
            'valor' => number_format($solicitud->valor, 2), 'reglas' => $reglas,
            'firma' => $this->firmaReglas($solicitud, $reglas),
        ]);
    }

    public function aceptar($id, $decisiones = [], $firma = null)
    {
        $this->resetErrorBag();
        $advertencias = request()->attributes->get('asientos_descuadrados', []);
        try {
            DB::transaction(function () use ($id, $decisiones, $firma) {
                $solicitud = $this->solicitudEmpresa($id, true);
                $this->validarPendiente($solicitud);
                $cuenta = CustomerTipoAhorros::where('company_id', $solicitud->company_id)
                    ->where('customer_id', $solicitud->customer_id)->lockForUpdate()->findOrFail($solicitud->customer_tipo_ahorro_id);
                $reglas = $this->reglasDeposito($solicitud, $cuenta, true);
                if (($firma !== null || $reglas) && $firma !== $this->firmaReglas($solicitud, $reglas)) {
                    throw ValidationException::withMessages(['solicitud' => 'Confirma nuevamente el depósito y sus reglas vigentes.']);
                }
                foreach ($reglas as $indice => $regla) {
                    $decision = $decisiones[$regla['id']] ?? ($regla['multa'] ? null : $regla['valor']);
                    if ($decision === null) {
                        throw ValidationException::withMessages(['solicitud' => 'Falta confirmar si se cobra la multa de ' . $regla['concepto']]);
                    }
                    $reglas[$indice]['valor_original'] = $regla['valor'];
                    if ($regla['multa'] && $decision === false) {
                        $reglas[$indice]['valor'] = '0.00';
                        continue;
                    }
                    // Las confirmaciones anteriores enviaban true para cobrar el importe original.
                    $importe = $regla['multa'] && $decision === true ? $regla['valor'] : $decision;
                    if (!is_string($importe) || !preg_match('/\A\d{1,6}(?:\.\d{1,2})?\z/', $importe) || (float) $importe <= 0) {
                        throw ValidationException::withMessages(['solicitud' => 'Importe inválido para ' . $regla['concepto'] . '. Usa un valor positivo de hasta seis enteros y dos decimales.']);
                    }
                    $reglas[$indice]['valor'] = number_format((float) $importe, 2, '.', '');
                }
                $this->procesarAprobacion($solicitud, $cuenta, $reglas, $decisiones);
            });
        } catch (\Throwable $error) {
            request()->attributes->set('asientos_descuadrados', $advertencias);
            throw $error;
        }
    }

    private function procesarAprobacion($solicitud, $cuenta, $reglas, $decisiones)
    {
        $id = $solicitud->id;
        $bovedaPrincipal = Bovedas::where('company_id', Auth::user()->company_id)
            ->where('principal', 1)
            ->first();
        if (!$bovedaPrincipal) {
            $color = 'danger';
            $mensaje = 'No tiene una boveda configurada como principal para continuar con la aprobación';
            $data = [
                'titulo' => 'Notificación',
                'color' => $color,
                'mensaje' => $mensaje
            ];
            $this->dispatchBrowserEvent('alerta', $data);
            return;
        }

        $customer = Customer::where('company_id', Auth::user()->company_id)->findOrFail($solicitud->customer_id);
        $transaccion = 'SOL';

        // Si viene desde Depositos buscar
        if (!empty($solicitud->type_transaction_id)) {
            $transactionBuscar = TypeTransaction::where('company_id', Auth::user()->company_id)->findOrFail($solicitud->type_transaction_id);
            $transaccion = $transactionBuscar->name_corto;
        }

        $transaction = TypeTransaction::where('company_id', Auth::user()->company_id)
            ->where('name_corto', $transaccion)
            ->first();
        $transaccionBoveda = 'INVA';
        $transactionBoveda = OperacionesDescargoBovedas::where('company_id', Auth::user()->company_id)
            ->where('nombre_corto', $transaccionBoveda)
            ->first();

        if (!$transaction || !$transactionBoveda || (float) $solicitud->valor <= 0) {
            throw ValidationException::withMessages(['solicitud' => 'Verifica el valor y la configuración del tipo de transacción y de la operación INVA.']);
        }

        // Dividir Pagos
        $dividirPagos = false;
        $cliente = Customer::where('company_id', Auth::user()->company_id)->findOrFail($solicitud->customer_id);
        $sumaValores = TipoAhorrosDetalle::where('company_id', Auth::user()->company_id)->where('tipo_ahorros_id', $cuenta->tipo_ahorros_id)->sum('valor');
        if (($this->saldoEnCuenta($cliente->id, $cuenta->id)) == 0 && $sumaValores != 0) {
            $customerTipoAhorro = CustomerTipoAhorros::find($cuenta->id);
            $cliente = Customer::find($cliente->id);
            $saldoCuenta = $this->saldoEnCuenta($cliente->id, $cuenta->id);
            $saldo = $saldoCuenta + $solicitud->valor;
            if (round((float) $sumaValores, 2) !== round((float) $saldo, 2)) {
                $mensaje = "<b>Cuenta de con valores iniciales: </b> la transacción que ingresa es <b> {$solicitud->valor} $</b> y lo que se debe ingresar es:<b> {$sumaValores} $</b>";
                $data = [
                    'titulo' => 'Adevertencia',
                    'color' => 'danger',
                    'mensaje' => $mensaje
                ];
                $this->dispatchBrowserEvent('alerta', $data);
                return;
            } else {
                $dividirPagos = true;
            }
        }

        $depositos = [];
        if (!$dividirPagos) {
            $tabla = 'customer_movimientos';
            $code = BaseController::generarCodigo($tabla, 9);
            $valorTotal = $this->valorTotalEmpresa();
            $data = [
                "code" => $code,
                "comprobante" => $solicitud->comprobante,
                // Nuevos
                "banco_id" => ((int) $solicitud->forma_pago_id !== 1) ? $solicitud->banco_id : null,
                "numero_deposito" => ((int) $solicitud->forma_pago_id !== 1) ? $solicitud->numero_deposito : null,
                "forma_pago_id" => $solicitud->forma_pago_id,
                "forma_pago_name" => (FormasPago::find($solicitud->forma_pago_id) != null) ?  FormasPago::find($solicitud->forma_pago_id)->nombre : '',

                "company_id" => Auth::user()->company_id,
                "customer_id" => $customer->id,
                "customer_code" => $customer->code,
                "afecta" => $transaction->afecta,
                "customer_name" => $customer->nombres . ' ' . $customer->apellidos,
                "customer_ruc" => $customer->numero_documento,
                "customer_address" => $customer->direccion,
                "customer_telefono" => $customer->telefono,
                "customer_tipo_ahorro_id" => $solicitud->customer_tipo_ahorro_id,
                "type_transaction_id" => $transaction->id,
                "type_transaction_name" => $transaction->name,
                "type_transaction_action" => $transaction->action,
                "valor_movimiento" => $solicitud->valor,
                "saldo_general" => $valorTotal + $solicitud->valor,
                "observation" => $solicitud->observacion,
                "user_created_id" => Auth::user()->id,
                "date_created" => date('Y-m-d'),
                "hour_created" => date("H:i:s"),
            ];
            $movimientos = CustomerMovimiento::create($data);
            $depositos[] = $movimientos->id;
            $dataBov = [
                "company_id" => Auth::user()->company_id,
                "bancos_id" => (int) $solicitud->forma_pago_id !== 1 ? $solicitud->banco_id : null,
                "operaciones_descargo_bovedas_id" => $transactionBoveda->id,
                "boveda_origen_id" => $bovedaPrincipal->id,
                "boveda_destino_id" => $bovedaPrincipal->id,
                "valor" => $movimientos->valor_movimiento,
                "observacion" => $transactionBoveda->descripcion . ' , del cliente ' . $movimientos->customer_name . 'por el valor de $' . $movimientos->valor_movimiento,
                "fecha_creacion" => date('Y-m-d H:i:s'),
                "estado" => 'FINALIZADO',
                "customer_movimiento_solicitud_id" => $id,
                "customer_movimiento_id" => $movimientos->id,
            ];
            DescargoBovedasHeader::create($dataBov);
            CustomerHistorialController::guardarHistorialAutomatica($movimientos->code, $transaction->id, $movimientos->valor_movimiento, $customer->code, $movimientos->saldo_general, date('Y-m-d'), $movimientos->customer_tipo_ahorro_id);
            BaseController::guardarValoresCartola($solicitud->customer_tipo_ahorro_id, $customer->id, $movimientos, $transaction);

            $whatsappEnviar = 'Estimad@, *' . $customer->nombres . ' ' . $customer->apellidos . '* tu transacción ha sido procesada exitosamente, por el monto de: *' . $solicitud->valor . '$* Gracias por usar nuestros servicios de Caja de ' . Auth::user()->company->comercial_name;
            $whatsapp = new WhaEnvios();
            $whatsapp->company_id = Auth::user()->company_id;
            $whatsapp->envio_ahora = true;
            $whatsapp->es_transacion = true;
            $whatsapp->inmediato = true;
            $whatsapp->description = 'ENVIO DE WHATSAPP DESDE TRANSACCIONES';
            $whatsapp->type_transacction_id = $transaction->id;
            $whatsapp->type_transacction_name = $transaction->name;
            $whatsapp->proviene_id = $movimientos->id;
            $whatsapp->customer_id = $customer->id;
            $whatsapp->customer_name = $customer->nombres . ' ' . $customer->apellidos;
            $whatsapp->customer_celular = $customer->telefono;
            $whatsapp->whatsapp = $whatsappEnviar;
            $whatsapp->estado = 'PENDIENTE';
            $whatsapp->fecha_creacion = date('Y-m-d H:i:s');
            $whatsapp->fecha_envio = date('Y-m-d H:i:s');
            $whatsapp->save();
        } else {
            $detalle = TipoAhorrosDetalle::where('company_id', Auth::user()->company_id)->where('tipo_ahorros_id', $cuenta->tipo_ahorros_id)->get();
            $customer = Customer::where('company_id', Auth::user()->company_id)->findOrFail($solicitud->customer_id);
            foreach ($detalle as $key => $value) {
                if ($value->afecta == 'E') {
                    $transaccion = 'SE';
                } else {
                    $transaccion = 'SC';
                }
                $transaction = TypeTransaction::where('company_id', Auth::user()->company_id)
                    ->where('name_corto', $transaccion)
                    ->firstOrFail();
                $tabla = 'customer_movimientos';
                $code = BaseController::generarCodigo($tabla, 9);
                $valorTotal = $this->valorTotalEmpresa();
                $data = [
                    "code" => $code,
                    "comprobante" => $solicitud->comprobante,
                    // Nuevos
                    "banco_id" => ((int) $solicitud->forma_pago_id !== 1) ? $solicitud->banco_id : null,
                    "numero_deposito" => ((int) $solicitud->forma_pago_id !== 1) ? $solicitud->numero_deposito : null,
                    "forma_pago_id" => $solicitud->forma_pago_id,
                    "forma_pago_name" => (FormasPago::find($solicitud->forma_pago_id) != null) ? FormasPago::find($solicitud->forma_pago_id)->nombre : '',

                    "company_id" => Auth::user()->company_id,
                    "customer_id" => $customer->id,
                    "customer_code" => $customer->code,
                    "afecta" => $transaction->afecta,
                    "customer_name" => $customer->nombres . ' ' . $customer->apellidos,
                    "customer_ruc" => $customer->numero_documento,
                    "customer_address" => $customer->direccion,
                    "customer_telefono" => $customer->telefono,
                    "customer_tipo_ahorro_id" => $cuenta->id,
                    "tipo_ahorro_detalle_id" => $value->id,
                    "type_transaction_id" => $transaction->id,
                    "type_transaction_name" => $transaction->name,
                    "type_transaction_action" => $transaction->action,
                    "valor_movimiento" => $value->valor,
                    "saldo_general" => $valorTotal + $value->valor,
                    "observation" => $solicitud->observacion,
                    "user_created_id" => Auth::user()->id,
                    "date_created" => date('Y-m-d'),
                    "hour_created" => date("H:i:s"),
                ];
                $movimientos = CustomerMovimiento::create($data);
                $depositos[] = $movimientos->id;
                $dataBov = [
                    "company_id" => Auth::user()->company_id,
                    "bancos_id" => (int) $solicitud->forma_pago_id !== 1 ? $solicitud->banco_id : null,
                    "operaciones_descargo_bovedas_id" => $transactionBoveda->id,
                    "boveda_origen_id" => $bovedaPrincipal->id,
                    "boveda_destino_id" => $bovedaPrincipal->id,
                    "valor" => $movimientos->valor_movimiento,
                    "observacion" => $transactionBoveda->descripcion . ' , del cliente ' . $movimientos->customer_name . 'por el valor de $' . $movimientos->valor_movimiento,
                    "fecha_creacion" => date('Y-m-d H:i:s'),
                    "estado" => 'FINALIZADO',
                    "customer_movimiento_solicitud_id" => $id,
                    "customer_movimiento_id" => $movimientos->id,
                ];
                DescargoBovedasHeader::create($dataBov);
                CustomerHistorialController::guardarHistorialAutomatica($movimientos->code, $transaction->id, $movimientos->valor_movimiento, $customer->code, $movimientos->saldo_general, date('Y-m-d'), $movimientos->customer_tipo_ahorro_id);
                BaseController::guardarValoresCartola($solicitud->customer_tipo_ahorro_id, $customer->id, $movimientos, $transaction);

                $whatsappEnviar = 'Estimad@, *' . $customer->nombres . ' ' . $customer->apellidos . '* tu transacción ha sido procesada exitosamente, por el monto de: *' . $solicitud->valor . '$* Gracias por usar nuestros servicios de ' . Auth::user()->company->comercial_name;
                $whatsapp = new WhaEnvios();
                $whatsapp->company_id = Auth::user()->company_id;
                $whatsapp->envio_ahora = true;
                $whatsapp->es_transacion = true;
                $whatsapp->inmediato = true;
                $whatsapp->description = 'ENVIO DE WHATSAPP DESDE TRANSACCIONES';
                $whatsapp->type_transacction_id = $transaction->id;
                $whatsapp->type_transacction_name = $transaction->name;
                $whatsapp->proviene_id = $movimientos->id;
                $whatsapp->customer_id = $customer->id;
                $whatsapp->customer_name = $customer->nombres . ' ' . $customer->apellidos;
                $whatsapp->customer_celular = $customer->telefono;
                $whatsapp->whatsapp = $whatsappEnviar;
                $whatsapp->estado = 'PENDIENTE';
                $whatsapp->fecha_creacion = date('Y-m-d H:i:s');
                $whatsapp->fecha_envio = date('Y-m-d H:i:s');
                $whatsapp->save();
            }
        }
        if ($reglas) {
            $this->aplicarReglas($solicitud, $cuenta, $customer, $depositos, $reglas, $decisiones);
        }
        $solicitud->estado = 'APROBADO';
        $solicitud->save();
        $this->dispatchBrowserEvent('alerta', [
            'titulo' => 'Notificación', 'color' => 'success', 'mensaje' => 'Transacción aprobada con éxito',
        ]);
    }

    private function aplicarReglas($solicitud, $cuenta, $cliente, $depositos, $reglas, $decisiones)
    {
        $saldo = (int) round($this->saldoEnCuenta($cliente->id, $cuenta->id) * 100);
        $empresa = $solicitud->company_id;
        $debito = TypeTransaction::where('company_id', $empresa)->where('name_corto', 'DCT')
            ->where('action', 'R')->where('status', true)->first();
        foreach ($reglas as $indice => $regla) {
            $cobrar = !$regla['multa'] || $decisiones[$regla['id']] !== false;
            $reglas[$indice]['cobrar'] = $cobrar;
            if (!$cobrar) continue;

            $concepto = $regla['concepto'];
            if (!$regla['configuracion']) {
                throw ValidationException::withMessages(['solicitud' => "Vincula un asiento a la regla «{$concepto}» en Tipos de ahorro."]);
            }
            if (!$debito) {
                throw ValidationException::withMessages(['solicitud' => 'Configura una transacción de retiro DCT activa.']);
            }
            $saldo -= (int) round($regla['valor'] * 100);
            if ($saldo < 0) {
                throw ValidationException::withMessages(['solicitud' => "Saldo insuficiente para cobrar «{$concepto}». El depósito sigue pendiente."]);
            }

            $retiro = new CustomerMovimiento([
                'code' => BaseController::generarCodigo('customer_movimientos', 9),
                'company_id' => $empresa, 'customer_id' => $cliente->id,
                'customer_code' => $cliente->code, 'customer_tipo_ahorro_id' => $cuenta->id,
                'customer_name' => $cliente->nombres . ' ' . $cliente->apellidos,
                'customer_ruc' => $cliente->numero_documento, 'customer_address' => $cliente->direccion,
                'customer_telefono' => $cliente->telefono, 'banco_id' => $regla['banco'],
                'type_transaction_id' => $debito->id, 'type_transaction_name' => $debito->name,
                'type_transaction_action' => $debito->action, 'afecta' => $debito->afecta,
                'valor_movimiento' => $regla['valor'],
                'saldo_general' => round($this->valorTotalEmpresa() - $regla['valor'], 2),
                'observation' => ($regla['multa'] ? 'Multa autorizada' : 'Débito') . " - $concepto - Solicitud #{$solicitud->id}",
                'user_created_id' => Auth::id(), 'date_created' => date('Y-m-d'), 'hour_created' => date('H:i:s'),
            ]);
            $retiro->config_plan_regla_id = $regla['configuracion'];
            $retiro->save();
            $asiento = AsientosHeader::where('company_id', $empresa)->where('customer_movimiento_id', $retiro->id)
                ->where('status', true)->first();
            if (!$asiento || $asiento->pendiente_contable || $asiento->config_plan_header_id != $regla['configuracion']
                || !AsientosHeader::estaCuadrado($asiento->id)) {
                throw ValidationException::withMessages(['solicitud' =>
                    "No se pudo contabilizar «{$concepto}». Revisa la configuración #{$regla['configuracion']} y el período contable."]);
            }
            CustomerHistorialController::guardarHistorialAutomatica($retiro->code, $debito->id, $retiro->valor_movimiento,
                $cliente->code, $retiro->saldo_general, $retiro->date_created, $cuenta->id);
            BaseController::guardarValoresCartola($cuenta->id, $cliente->id, $retiro, $debito);
            $reglas[$indice]['retiro_id'] = $retiro->id;
            $reglas[$indice]['asiento_id'] = $asiento->id;
        }
        $solicitud->reglas_aprobacion = json_encode([
            'usuario_id' => Auth::id(), 'fecha' => now()->toDateTimeString(),
            'depositos' => $depositos, 'reglas' => $reglas,
        ], JSON_THROW_ON_ERROR);
    }

    private function valorTotalEmpresa()
    {
        $saldo = CustomerHistorial::where('company_id', Auth::user()->company_id)
            ->whereNotNull('customer_movimiento_code')->where('customer_movimiento_code', '!=', '')
            ->where('status', true)
            ->sum(DB::raw("CASE WHEN type_transaction_action = 'S' THEN valor_movimiento WHEN type_transaction_action = 'R' THEN -valor_movimiento ELSE 0 END"));
        return max(0, $saldo);
    }

    public function saldoEnCuenta($cliente_id, $cuenta_id)
    {
        $cliente = Customer::where('company_id', Auth::user()->company_id)->findOrFail($cliente_id);
        $ingresos = CustomerHistorial::where('company_id', Auth::user()->company_id)->where('customer_code', $cliente->code)
            ->where('type_transaction_action', 'S')
            // ->where('type_transaction_name', 'INGRESOS')
            ->where('customer_tipo_ahorro_id', $cuenta_id)
            ->where('status', true)
            ->sum('valor_movimiento');
        $egresos = CustomerHistorial::where('company_id', Auth::user()->company_id)->where('customer_code', $cliente->code)
            ->where('type_transaction_action', 'R')
            // ->where('type_transaction_name', 'EGRESOS')
            ->where('customer_tipo_ahorro_id', $cuenta_id)
            ->where('status', true)
            ->sum('valor_movimiento');
        $valor = $ingresos - $egresos;
        $saldoCuenta = number_format(round($valor, 2), 2, '.', '');
        return $saldoCuenta;
    }

    public function seleccionar($id)
    {
        $this->limpiarFormulario();
        $solicitud = $this->solicitudEmpresa($id);
        $this->validarPendiente($solicitud);
        $this->movimiento = $id;
    }

    public function storeRechazar()
    {
        $this->razon_rechazo = trim($this->razon_rechazo);
        $this->validate([
            "razon_rechazo" => "required|string|max:1000",
        ]);

        DB::transaction(function () {
            $solicitud = $this->solicitudEmpresa($this->movimiento, true);
            $this->validarPendiente($solicitud);
            $solicitud->estado = "RECHAZADO";
            $solicitud->razon_rechazado = $this->razon_rechazo;
            $solicitud->fecha_rechazado = date('Y-m-d H:i:s');
            $solicitud->user_rechazado = Auth::user()->id;
            $solicitud->save();
        });
        $color = 'success';
        $mensaje = 'Solicitud rechazada correctamente';
        $data = [
            'titulo' => 'Notificación',
            'color' => $color,
            'mensaje' => $mensaje
        ];
        $this->limpiarFormulario();
        $this->dispatchBrowserEvent('alerta', $data);
        $this->dispatchBrowserEvent('closeModal');
    }

    public function render()
    {
        $movimientos = CustomerMovimientoSolicitud::select(
            'customer_movimiento_solicitud.*',
            'customer.numero_documento',
            'customer.nombres',
            'customer.apellidos',
            'bancos.nombre as banco',
            'bancos.numero_cuenta as numero_cuenta',
            'cta.codigo as cuenta_numero',
            'cta.tipo_ahorros_id as cuenta_tipo_id'
        )
            ->leftJoin('customer', 'customer_movimiento_solicitud.customer_id', '=', 'customer.id')
            ->leftJoin('bancos', 'customer_movimiento_solicitud.banco_id', '=', 'bancos.id')
            ->leftJoin('customer_tipo_ahorros as cta', 'customer_movimiento_solicitud.customer_tipo_ahorro_id', '=', 'cta.id')
            ->where('customer_movimiento_solicitud.company_id', Auth::user()->company_id)
            ->where('customer.company_id', Auth::user()->company_id)
            ->with('customerTipoAhorro.tipoAhorros')
            ->when($this->estadoFiltro !== '', function ($query) {
                $query->where('customer_movimiento_solicitud.estado', $this->estadoFiltro);
            })
            ->where(function ($query) {
                $query->where('customer.numero_documento', 'like', '%' . $this->search . '%')
                    ->orWhere('customer.nombres', 'like', '%' . $this->search . '%')
                    ->orWhere('customer.apellidos', 'like', '%' . $this->search . '%')
                    ->orWhere('cta.codigo', 'like', '%' . $this->search . '%')
                    ->orWhere('customer_movimiento_solicitud.comprobante', 'like', '%' . $this->search . '%');
            })
            ->orderBy('customer_movimiento_solicitud.id', 'desc')
            ->paginate(20);

        return view('livewire.customer-movimiento-aprobacion.customer-movimiento-aprobacion-component', compact('movimientos'));
    }
}
