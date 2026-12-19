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
        $letra = CreditFolderDetail::where('company_id', Auth::user()->company_id)->findOrFail($id);
        $data = [
            'id' => $id,
            'customer_tipo_id' => $customer_tipo_id,
            'mora' => $mora,
            'letra' => $letra,
            'cabecera' => CreditFolderHeader::where('company_id', Auth::user()->company_id)->where('code', $letra->code_folder_header)->first(),
        ];
        $this->dispatchBrowserEvent('notificarAccion', $data);
    }

    public function debitoAutomatico($id, $customer_tipo_id, $mora)
    {
        try {
            [$pago, $resultado] = DB::transaction(function () use ($id, $customer_tipo_id, $mora) {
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
                $valor = round($cuota->valor_cuota + $interes, 2);
                if ($valor <= 0 || round(BaseController::saldoCuentaCliente($cuenta->id), 2) < $valor) {
                    throw new \DomainException('Importe inválido o saldo insuficiente.');
                }
                $debito = BaseController::descargoAutomaticoCuentaCredito($valor, $cuenta->id, $cuota, $credito);
                $pago = BaseController::pagoAutomaticoLetraCredito($valor, $cuota, $interes, $credito);
                $resultado = \App\Models\AsientosHeader::recalcularAsientos($debito->id);
                if ($resultado['code'] !== '200') {
                    throw new \DomainException($resultado['msg']);
                }
                return [$pago, $resultado];
            });
            $revision = !empty($resultado['warning']);
            $color = $revision ? 'warning' : 'success';
            $mensaje = isset($resultado['egreso_id'], $resultado['ingreso_id'])
                ? "Pago realizado. Egreso #{$resultado['egreso_id']} e ingreso #{$resultado['ingreso_id']}."
                : 'Débito automático realizado correctamente.';
            if ($revision) {
                $mensaje .= " Revisa el ingreso en /asientos. No repitas el débito.";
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
            ->leftjoin('customer_tipo_ahorros', 'customer.id', '=', 'customer_tipo_ahorros.customer_id')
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
        return view('livewire.debito-automatico.debito-automatico-component', compact('detalle'));
    }
}
