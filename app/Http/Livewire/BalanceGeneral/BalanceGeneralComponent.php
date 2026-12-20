<?php

namespace App\Http\Livewire\BalanceGeneral;

use App\Models\AsientosDetalle;
use App\Models\PlanCuentas;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;
use Carbon\Carbon;

class BalanceGeneralComponent extends Component
{
    use WithPagination, \App\Http\Livewire\ConCierreContable;

    private const REPORTE = 'balance';
    protected $paginationTheme = 'bootstrap';

    public $fechaInicio;
    public $fechaFin;
    public $filtroSaldo = 'todos';
    public $perPage = 100;
    public $cuentaDetalleId;
    public $subcuentaDetalleId;

    protected $listeners = ['cerrarDetalleBalance'];

    private const VALOR_NETO = 'CASE WHEN asientos_detalle.debe_haber = 1 THEN asientos_detalle.valor ELSE -asientos_detalle.valor END';

    public function mount()
    {
        $this->fechaInicio = date('Y-01-01');
        $this->fechaFin = date('Y-m-d');
        $this->cargarPeriodo();
    }
    public function updated($property)
    {
        if ($this->actualizarPeriodo($property)) {
            $this->cuentaDetalleId = $this->subcuentaDetalleId = null;
            $this->resetPage('detallePage');
        }
    }

    public function render()
    {
        [$archivo, , $filas, $bloqueado] = $this->leerReporte();
        $planCuentas = $this->paginarColeccion($filas);

        return view('livewire.balance-general.balance-general-component', [
            'planCuentas' => $planCuentas,
            'archivo' => $archivo,
            'bloqueado' => $bloqueado,
            'detalle' => !$archivo && $this->cuentaDetalleId ? $this->detalleCuenta() : null,
        ]);
    }

    public function abrirDetalleBalance(int $cuentaId)
    {
        $this->cuentaDetalleId = $this->consultarCuentaDetalle($cuentaId)->id;
        $this->seleccionarSubcuenta(null);
        $this->dispatchBrowserEvent('balance-detalle-abrir');
    }

    public function cerrarDetalleBalance()
    {
        $this->cuentaDetalleId = null;
        $this->seleccionarSubcuenta(null);
    }

    public function seleccionarSubcuenta(?int $cuentaId = null)
    {
        $this->subcuentaDetalleId = $cuentaId;
        $this->resetPage('detallePage');
    }

    private function consultarCuentaDetalle($cuentaId)
    {
        return PlanCuentas::where('company_id', Auth::user()->company_id)
            ->where('estado_resultados', 0)
            ->findOrFail($cuentaId);
    }

    private function nivelCuenta(PlanCuentas $cuenta): int
    {
        $nivel = 1;

        while ($nivel < 7 && $cuenta->{'nivel' . $nivel} !== null && $cuenta->{'nivel' . ($nivel + 1)} !== null) {
            $nivel++;
        }

        return $nivel;
    }

    private function movimientosCuenta(PlanCuentas $cuenta)
    {
        $companyId = Auth::user()->company_id;
        $consulta = AsientosDetalle::query()
            ->join('plan_cuentas', 'asientos_detalle.plan_cuentas_id', '=', 'plan_cuentas.id')
            ->join('asientos_header', 'asientos_detalle.asientos_header_id', '=', 'asientos_header.id')
            ->where('plan_cuentas.company_id', $companyId)
            ->where('asientos_header.company_id', $companyId)
            ->where('asientos_detalle.company_id', $companyId)
            ->where('asientos_header.status', 1)
            ->where('asientos_detalle.status', 1)
            ->whereBetween(DB::raw('DATE(asientos_header.fecha_contable)'), [
                Carbon::parse($this->fechaInicio)->format('Y-m-d'),
                Carbon::parse($this->fechaFin)->format('Y-m-d'),
            ]);

        $nivelCuenta = $this->nivelCuenta($cuenta);
        for ($nivel = 1; $nivel <= $nivelCuenta; $nivel++) {
            $campo = 'nivel' . $nivel;
            $consulta->where('plan_cuentas.' . $campo, $cuenta->{$campo});
        }

        return $consulta;
    }

    private function detalleCuenta(): array
    {
        $cuenta = $this->consultarCuentaDetalle($this->cuentaDetalleId);
        $consulta = $this->movimientosCuenta($cuenta);
        $totales = (clone $consulta)->selectRaw(
            'COALESCE(SUM(CASE WHEN asientos_detalle.debe_haber = 1 THEN asientos_detalle.valor ELSE 0 END), 0) AS debe,
            COALESCE(SUM(CASE WHEN asientos_detalle.debe_haber = 1 THEN 0 ELSE asientos_detalle.valor END), 0) AS haber,
            COALESCE(SUM(' . self::VALOR_NETO . '), 0) AS neto'
        )->first();

        $agrupada = (clone $consulta)->where('plan_cuentas.id', '<>', $cuenta->id)->exists();
        $subcuenta = null;
        $subcuentas = null;
        $movimientos = null;

        if ($agrupada && $this->subcuentaDetalleId) {
            $subcuenta = (clone $consulta)->where('plan_cuentas.id', $this->subcuentaDetalleId)
                ->select('plan_cuentas.id', 'plan_cuentas.codigo', 'plan_cuentas.nombre')->first();
        }

        if ($agrupada && !$subcuenta) {
            $subcuentas = $consulta->select('plan_cuentas.id', 'plan_cuentas.codigo', 'plan_cuentas.nombre')
                ->selectRaw('SUM(' . self::VALOR_NETO . ') AS neto')
                ->groupBy('plan_cuentas.id', 'plan_cuentas.codigo', 'plan_cuentas.nombre')
                ->orderBy('plan_cuentas.codigo')
                ->orderBy('plan_cuentas.id')
                ->paginate(15, ['*'], 'detallePage');
        } else {
            if ($subcuenta) {
                $consulta->where('plan_cuentas.id', $subcuenta->id);
            }

            $movimientos = $consulta->with('asientos.concepto')
                ->select('asientos_detalle.id', 'asientos_detalle.asientos_header_id', 'asientos_detalle.debe_haber', 'asientos_detalle.valor')
                ->orderByDesc('asientos_header.fecha_contable')
                ->orderByDesc('asientos_detalle.id')
                ->paginate(15, ['*'], 'detallePage');
        }

        return compact('cuenta', 'totales', 'subcuenta', 'subcuentas', 'movimientos');
    }

    private function paginarColeccion($coleccion)
    {
        $currentPage = Paginator::resolveCurrentPage();
        $currentItems = $coleccion->slice(($currentPage - 1) * $this->perPage, $this->perPage)->all();

        return new LengthAwarePaginator(
            $currentItems,
            $coleccion->count(),
            $this->perPage,
            $currentPage,
            ['path' => Paginator::resolveCurrentPath()]
        );
    }
}
