<?php

namespace App\Http\Livewire\BalanceGeneral;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Livewire\Component;
use Livewire\WithPagination;

class BalanceGeneralComponent extends Component
{
    use WithPagination, \App\Http\Livewire\ConCierreContable, \App\Http\Livewire\ConDetalleCuenta;

    private const REPORTE = 'balance';
    protected $paginationTheme = 'bootstrap';

    public $fechaInicio;
    public $fechaFin;
    public $filtroSaldo = 'todos';
    public $perPage = 100;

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
