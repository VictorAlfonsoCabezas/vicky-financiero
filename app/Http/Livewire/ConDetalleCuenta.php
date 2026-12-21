<?php

namespace App\Http\Livewire;

use App\Models\AsientosDetalle;
use App\Models\PlanCuentas;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

trait ConDetalleCuenta
{
    public $cuentaDetalleId;
    public $subcuentaDetalleId;

    protected function getListeners()
    {
        return ['cerrarDetalleBalance'];
    }

    private $valorNeto = 'CASE WHEN asientos_detalle.debe_haber = 1 THEN asientos_detalle.valor ELSE -asientos_detalle.valor END';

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
            ->where('estado_resultados', self::REPORTE === 'resultados')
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
            COALESCE(SUM(' . $this->valorNeto . '), 0) AS neto'
        )->first();

        if (self::REPORTE === 'resultados') {
            $totales->neto = abs($totales->neto);
        }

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
                ->selectRaw('SUM(' . $this->valorNeto . ') AS neto')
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
}
