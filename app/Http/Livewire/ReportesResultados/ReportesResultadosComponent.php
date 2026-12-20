<?php

namespace App\Http\Livewire\ReportesResultados;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Livewire\Component;
use Livewire\WithPagination;

class ReportesResultadosComponent extends Component
{
    use WithPagination, \App\Http\Livewire\ConCierreContable;

    private const REPORTE = 'resultados';

    protected $paginationTheme = 'bootstrap';

    public $fechaInicio;
    public $fechaFin;
    public $filtroSaldo;
    public $perPage = 100;
    public $totalIngresos = 0;
    public $totalGastos = 0;
    public $resultadoPeriodo = 0;

    public function mount()
    {
        $this->fechaInicio = $this->fechaInicio ?: date('Y-01-01');
        $this->fechaFin = $this->fechaFin ?: date('Y-m-d');
        $this->filtroSaldo = $this->filtroSaldo ?: 'todos';
        $this->cargarPeriodo();
    }

    public function updated($property)
    {
        $this->actualizarPeriodo($property);
    }

    public function render()
    {
        [$archivo, $datos, $filas, $bloqueado] = $this->leerReporte();
        $this->totalIngresos = $datos->ingresos;
        $this->totalGastos = $datos->gastos;
        $this->resultadoPeriodo = $datos->resultado;
        $planCuentas = $this->paginarColeccion($filas);
        return view('livewire.reportes-resultados.reportes-resultados-component',
            compact('planCuentas', 'archivo', 'bloqueado'));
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
