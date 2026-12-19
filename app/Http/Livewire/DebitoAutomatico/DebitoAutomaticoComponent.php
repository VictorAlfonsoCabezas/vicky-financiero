<?php

namespace App\Http\Livewire\DebitoAutomatico;

use App\Http\Controllers\Base\BaseController;
use App\Models\CreditFolderHeader;
use App\Models\CreditFolderDetail;
use App\Models\TypeTransaction;
use App\Models\WhaEnvios;
use App\Models\Customer;
use App\Models\CustomerHistorial;
use App\Models\CustomerTipoAhorros;
use App\Models\TipoAhorrosDetalle;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class DebitoAutomaticoComponent extends Component
{
    use WithPagination;
    protected $paginationTheme = 'bootstrap';

    protected $listeners = ['debitoAutomatico'];

    public $fechaInicio;
    public $fechaFin;
    public $search = '';


    public function __construct()
    {
        $this->fechaInicio = date('Y-01-01');
        $this->fechaFin = date('Y-m-d');
    }

    public function debitoAutomaticonotificacion($id, $customer_tipo_id, $mora)
    {
        $empresa = Auth::user()->company_id;
        $letra = CreditFolderDetail::where('company_id', $empresa)->where('status', 'PENDIENTE')->findOrFail($id);
        $credito = CreditFolderHeader::where('company_id', $empresa)->where('code', $letra->code_folder_header)
            ->where('status', 'ENTREGADO')->firstOrFail();
        $cuenta = CustomerTipoAhorros::where('company_id', $empresa)->where('customer_id', $credito->customer_id)
            ->where('status', true)->findOrFail($customer_tipo_id);
        $interes = $mora ? round(BaseController::calculoInteresMoraLetraValorMensual($id), 2) : 0;
        $this->dispatchBrowserEvent('notificarAccion', [
            'id' => $id, 'customer_tipo_id' => $cuenta->id, 'mora' => $mora,
            'socio' => $credito->customer_name, 'credito' => $credito->code, 'numero' => $letra->numero_cuota,
            'cuota' => (int) round($letra->valor_cuota * 100), 'interes' => (int) round($interes * 100),
            'total' => self::totalCentavos($letra, $interes),
            'saldo' => (int) round(BaseController::saldoCuentaCliente($cuenta->id) * 100),
        ]);
    }

    private static function totalCentavos($cuota, $interes)
    {
        return (int) round(($cuota->valor_cuota + $interes + $cuota->faltante_anterior_cuota
            - $cuota->saldo_anterior_cuota) * 100);
    }

    private function trasladarFaltante($cuota, int $centavos)
    {
        $siguiente = CreditFolderDetail::where('company_id', $cuota->company_id)
            ->where('code_folder_header', $cuota->code_folder_header)
            ->where('numero_cuota', '>', $cuota->numero_cuota)
            ->orderBy('numero_cuota')->lockForUpdate()->first();
        if (!$siguiente) {
            $siguiente = new CreditFolderDetail([
                'company_id' => $cuota->company_id, 'code_folder_header' => $cuota->code_folder_header,
                'numero_cuota' => $cuota->numero_cuota + 1, 'status' => 'PENDIENTE',
                'date_vencimiento' => \Carbon\Carbon::parse($cuota->date_vencimiento)->addMonthNoOverflow()->toDateString(),
                'valor_cuota' => 0, 'user_pay_id' => Auth::id(),
            ]);
        }
        if ($siguiente->status !== 'PENDIENTE' || $siguiente->faltante_anterior_cuota > 0) {
            throw new \DomainException('Revisa la siguiente letra. No se puede trasladar el faltante automáticamente.');
        }
        $cuota->faltante_prox_cuota = $siguiente->faltante_anterior_cuota = $centavos / 100;
        $siguiente->saveOrFail();
    }

    public function debitoAutomatico($id, $customer_tipo_id, $mora, $importe = null, $totalMostrado = null)
    {
        try {
            [$pago, $resultado] = DB::transaction(function () use ($id, $customer_tipo_id, $mora, $importe, $totalMostrado) {
                $empresa = Auth::user()->company_id;
                $cuota = CreditFolderDetail::where('company_id', $empresa)->where('status', 'PENDIENTE')
                    ->lockForUpdate()->find($id);
                if (!$cuota) {
                    throw new \DomainException('La cuota ya no está pendiente.');
                }
                $credito = CreditFolderHeader::where('company_id', $empresa)->where('status', 'ENTREGADO')
                    ->where('code', $cuota->code_folder_header)->lockForUpdate()->firstOrFail();
                $cuenta = CustomerTipoAhorros::where('company_id', $empresa)->where('customer_id', $credito->customer_id)
                    ->where('status', true)->lockForUpdate()->findOrFail($customer_tipo_id);
                $tipo = \App\Models\TipoAhorros::where('company_id', $empresa)->findOrFail($cuenta->tipo_ahorros_id);
                if ($tipo->descargo_creditos !== null && !$tipo->descargo_creditos) {
                    throw new \DomainException('La cuenta no admite débitos de crédito.');
                }
                if (CreditFolderDetail::where('company_id', $empresa)->where('code_folder_header', $credito->code)
                    ->where('status', 'PENDIENTE')->where('numero_cuota', '<', $cuota->numero_cuota)->exists()) {
                    throw new \DomainException('Paga primero la cuota anterior pendiente. No se debitó ningún valor.');
                }
                $interes = $mora ? round(BaseController::calculoInteresMoraLetraValorMensual($id), 2) : 0;
                $total = self::totalCentavos($cuota, $interes);
                if ($totalMostrado !== null && $totalMostrado !== $total) {
                    throw new \DomainException('El total cambió. Vuelve a consultar la letra antes de pagar.');
                }
                if ($importe !== null && (!is_scalar($importe) || is_bool($importe)
                    || !preg_match('/^\d{1,10}(\.\d{1,2})?$/D', (string) $importe))) {
                    throw new \DomainException('Ingresa un importe con hasta dos decimales.');
                }
                $pagado = $importe === null ? $total : (int) round($importe * 100);
                if ($pagado <= 0 || $pagado > $total) {
                    throw new \DomainException('El importe debe ser positivo y no superar la deuda de la letra.');
                }
                $valor = $pagado / 100;
                if ($valor <= 0 || round(BaseController::saldoCuentaCliente($cuenta->id), 2) < $valor) {
                    throw new \DomainException('Importe inválido o saldo insuficiente.');
                }
                if ($pagado < $total) {
                    $this->trasladarFaltante($cuota, $total - $pagado);
                }
                BaseController::descargoAutomaticoCuentaCredito($valor, $cuenta->id, $cuota, $credito);
                $pago = BaseController::pagoAutomaticoLetraCredito($valor, $cuota, $interes, $credito);
                $resultado = \App\Models\AsientosHeader::recalcularAsientos($pago->id);
                if ($resultado['code'] !== '200') {
                    throw new \DomainException($resultado['msg']);
                }
                if (empty($resultado['PCA']) || !empty($resultado['skipped'])) {
                    throw new \DomainException('No se generó PCA. No se realizó el débito. ' . $resultado['msg']);
                }
                if ($pagado < $total) {
                    $resultado['msg'] .= sprintf(' Abono $%.2f. Pasan $%.2f a la siguiente letra.', $valor, ($total - $pagado) / 100);
                }
                return [$pago, $resultado];
            });
            $revision = !empty($resultado['warning']);
            $color = $revision ? 'warning' : 'success';
            $mensaje = 'Pago realizado. ' . $resultado['msg'];
            if ($revision) {
                $mensaje .= " Revisa /asientos. No repitas el débito.";
            }
        } catch (\DomainException $e) {
            $color = 'danger';
            $mensaje = $e->getMessage();
        } catch (\Throwable $e) {
            report($e);
            $color = 'danger';
            $mensaje = 'No se pudo completar el débito. Revisa la cuota y la configuración contable.';
        }
        if (isset($pago)) {
            try {
                BaseController::enviarMail($pago);
            } catch (\Throwable $e) {
                report($e);
                $mensaje .= ' No se pudo enviar el correo.';
            }
        }
        $data = [
            'titulo' => 'Notificación',
            'color' => $color,
            'mensaje' => $mensaje
        ];
        $this->dispatchBrowserEvent('alerta', $data);
    }

    public function envioWhatsapp($id)
    {
        $letra = CreditFolderDetail::where('company_id', Auth::user()->company_id)->findOrFail($id);
        $header = CreditFolderHeader::where('company_id', Auth::user()->company_id)->where('code', $letra->code_folder_header)->first();
        $customer = Customer::find($header->customer_id);
        $transaction = TypeTransaction::where('company_id', Auth::user()->company_id)
            ->where('name_corto', 'NTC')
            ->first();
        $whatsappEnviar = 'Estimad@, *' . $customer->nombres . ' ' . $customer->apellidos . '* la fecha de pago de su letra *#' . $letra->numero_cuota . '* correspondiente al préstamo  *#' . $header->code . '* es o fue el *' . $letra->date_vencimiento . '*. Esperamos se acerque a realizar su pago en caso de ya haberlo hecho omita el presente mensaje.';
        $whatsapp = new WhaEnvios();
        $whatsapp->company_id = Auth::user()->company_id;
        $whatsapp->envio_ahora = true;
        $whatsapp->es_transacion = true;
        $whatsapp->inmediato = true;
        $whatsapp->description = 'ENVIO DE WHATSAPP DESDE TRANSACCIONES';
        $whatsapp->type_transacction_id = $transaction->id;
        $whatsapp->type_transacction_name = $transaction->name;
        $whatsapp->customer_id = $customer->id;
        $whatsapp->customer_name = $customer->nombres . ' ' . $customer->apellidos;
        $whatsapp->customer_celular = $customer->telefono;
        $whatsapp->whatsapp = $whatsappEnviar;
        $whatsapp->estado = 'PENDIENTE';
        $whatsapp->fecha_creacion = date('Y-m-d H:i:s');
        $whatsapp->fecha_envio = date('Y-m-d H:i:s');
        $whatsapp->save();

        $whatsappEnvio = WhaEnvios::find($whatsapp->id);
        $data = [
            'code' => '200',
            'telefono' => '593' . strval($whatsappEnvio->customer_celular),
            'mensaje' => $whatsappEnvio->whatsapp,
        ];
        $this->dispatchBrowserEvent('whatsapp', $data);
    }

    public function incluirPrimeraCuota(int $id)
    {
        $cuota = CreditFolderDetail::where('company_id', Auth::user()->company_id)->findOrFail($id);
        $fecha = CreditFolderDetail::where('company_id', $cuota->company_id)
            ->where('code_folder_header', $cuota->code_folder_header)
            ->where('status', 'PENDIENTE')->orderBy('numero_cuota')->value('date_vencimiento');
        if ($fecha) {
            $this->fechaInicio = min($this->fechaInicio, $fecha);
            $this->fechaFin = max($this->fechaFin, $fecha);
            $this->resetPage();
        }
    }

    public function updated($property)
    {
        if (in_array($property, ['search', 'fechaInicio', 'fechaFin'], true)) {
            $this->resetPage();
        }
    }

    private function cargarSaldos($filas)
    {
        // Agrupar solo las cuentas de la página, aunque varias cuotas usen la misma.
        $ids = $filas->pluck('customer_tipo_ahorros_id')->filter()->unique();
        if ($ids->isEmpty()) {
            return;
        }
        $saldos = CustomerHistorial::whereIn('customer_tipo_ahorro_id', $ids)
            ->where('status', true)
            ->selectRaw("customer_tipo_ahorro_id, customer_code, SUM(CASE type_transaction_action
                WHEN 'S' THEN valor_movimiento WHEN 'R' THEN -valor_movimiento ELSE 0 END) as saldo")
            ->groupBy('customer_tipo_ahorro_id', 'customer_code')->get()
            ->keyBy(function ($fila) {
                return $fila->customer_tipo_ahorro_id . ':' . $fila->customer_code;
            });
        $bloqueados = TipoAhorrosDetalle::whereIn('tipo_ahorros_id', $filas->pluck('tipo_ahorros_id')->unique())
            ->where('bloqueado', true)->selectRaw('tipo_ahorros_id, SUM(valor) as total')
            ->groupBy('tipo_ahorros_id')->pluck('total', 'tipo_ahorros_id');

        foreach ($filas as $fila) {
            if ($fila->customer_tipo_ahorros_id) {
                $clave = $fila->customer_tipo_ahorros_id . ':' . $fila->codigo_socio;
                $saldo = round($saldos->get($clave)->saldo ?? 0, 2);
                $fila->saldo_disponible = max(0, round($saldo - $bloqueados->get($fila->tipo_ahorros_id, 0), 2));
            }
        }
    }

    public function render()
    {
        // La validación de pago incluye las cuotas fuera del período visible.
        $primeras = CreditFolderDetail::where('company_id', Auth::user()->company_id)
            ->where('status', 'PENDIENTE')
            ->selectRaw('code_folder_header, MIN(numero_cuota) as primera_pendiente')
            ->groupBy('code_folder_header');

        $detalle = CreditFolderDetail::select(
            'credit_folder_details.*',
            'orden.primera_pendiente',
            'primera.date_vencimiento as vencimiento_primera',
            'credit_folder_headers.id as credit_folder_headers_id',
            DB::raw("CONCAT(customer.nombres, ' ', customer.apellidos) as nombre_completo"),
            'customer.numero_documento',
            'customer.code as codigo_socio',
            'customer_tipo_ahorros.tipo_ahorros_id',
            DB::raw("DATEDIFF(NOW(), credit_folder_details.date_vencimiento) as dias_mora"),
            'tipo_ahorros.name as tipo_ahorro_name',
            'tipo_ahorros.class as tipo_ahorro_class',
            'customer_tipo_ahorros.id as customer_tipo_ahorros_id',
        )
            ->joinSub($primeras, 'orden', 'orden.code_folder_header', '=', 'credit_folder_details.code_folder_header')
            ->join('credit_folder_details as primera', function ($join) {
                $join->on('primera.company_id', '=', 'credit_folder_details.company_id')
                    ->on('primera.code_folder_header', '=', 'orden.code_folder_header')
                    ->on('primera.numero_cuota', '=', 'orden.primera_pendiente')
                    ->where('primera.status', 'PENDIENTE');
            })
            ->leftjoin('credit_folder_headers', 'credit_folder_details.code_folder_header', '=', 'credit_folder_headers.code')
            ->leftjoin('customer', 'credit_folder_headers.customer_id', '=', 'customer.id')
            ->leftJoin('customer_tipo_ahorros', function ($join) {
                $join->on('customer.id', '=', 'customer_tipo_ahorros.customer_id')
                    ->on('customer_tipo_ahorros.company_id', '=', 'credit_folder_details.company_id')
                    ->where('customer_tipo_ahorros.status', true);
            })
            ->leftjoin('tipo_ahorros', 'customer_tipo_ahorros.tipo_ahorros_id', '=', 'tipo_ahorros.id')
            ->where('credit_folder_details.company_id', Auth::user()->company_id)
            ->where('credit_folder_details.status', 'PENDIENTE')
            ->where('credit_folder_headers.company_id', Auth::user()->company_id)
            ->where('credit_folder_headers.status', 'ENTREGADO')
            ->whereBetween('credit_folder_details.date_vencimiento', [$this->fechaInicio, $this->fechaFin])
            ->where(function ($query) {
                $query->where('customer.nombres', 'like', '%' . $this->search . '%')
                    ->orWhere('customer.apellidos', 'like', '%' . $this->search . '%')
                    ->orWhere('customer.numero_documento', 'like', '%' . $this->search . '%');
            })

            ->where(function ($query) {
                $query->whereRaw("tipo_ahorros.descargo_creditos = true OR tipo_ahorros.descargo_creditos IS NULL");
            })
            ->orderBy('vencimiento_primera')
            ->orderBy('credit_folder_headers.id')
            ->orderBy('credit_folder_details.numero_cuota')
            ->orderBy('credit_folder_details.id')
            ->groupBy('credit_folder_details.id')
            ->paginate(50);
        $this->cargarSaldos($detalle->getCollection());
        return view('livewire.debito-automatico.debito-automatico-component', compact('detalle'));
    }
}
