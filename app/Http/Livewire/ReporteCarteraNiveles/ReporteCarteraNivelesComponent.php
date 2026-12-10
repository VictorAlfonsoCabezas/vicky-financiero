<?php

namespace App\Http\Livewire\ReporteCarteraNiveles;

use App\Exports\ReporteCarteraNiveles\ReporteCarteranivelesExport;
use App\Models\Company;
use App\Support\ReporteCarteraNiveles;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

class ReporteCarteraNivelesComponent extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public $fecha_inicio;
    public $fecha_fin;
    public $desdeAplicado;
    public $hastaAplicado;

    public function mount()
    {
        $hoy = today();
        $this->fecha_inicio = $this->desdeAplicado = $hoy->copy()->startOfMonth()->toDateString();
        $this->fecha_fin = $this->hastaAplicado = $hoy->toDateString();
    }

    public function updated($campo)
    {
        if (in_array($campo, ['fecha_inicio', 'fecha_fin'], true)) {
            $this->aplicarPeriodo();
        }
    }

    private function aplicarPeriodo()
    {
        $this->validate([
            'fecha_inicio' => ['required', 'date_format:Y-m-d'],
            'fecha_fin' => ['required', 'date_format:Y-m-d', 'after_or_equal:fecha_inicio', 'before_or_equal:' . today()->toDateString()],
        ], [
            'fecha_inicio.required' => 'Ingresa el inicio del período.',
            'fecha_fin.required' => 'Ingresa la fecha de corte.',
            'fecha_inicio.date_format' => 'Ingresa una fecha válida.',
            'fecha_fin.date_format' => 'Ingresa una fecha válida.',
            'fecha_fin.after_or_equal' => 'El corte debe ser igual o posterior al inicio.',
            'fecha_fin.before_or_equal' => 'El corte debe ser hoy o una fecha anterior.',
        ]);

        $this->desdeAplicado = $this->fecha_inicio;
        $this->hastaAplicado = $this->fecha_fin;
        $this->resetPage();
    }

    public function export()
    {
        $empresa = Company::findOrFail(Auth::user()->company_id);

        return Excel::download(
            new ReporteCarteranivelesExport($empresa, $this->desdeAplicado, $this->hastaAplicado),
            "cartera-{$this->desdeAplicado}-al-{$this->hastaAplicado}.xlsx"
        );
    }

    public function render()
    {
        $empresa = Company::findOrFail(Auth::user()->company_id);
        $reporte = new ReporteCarteraNiveles();
        $cuotas = $reporte->consulta($empresa, $this->desdeAplicado, $this->hastaAplicado)->paginate(15);
        $reporte->calcular($cuotas->getCollection(), $empresa, $this->hastaAplicado);

        return view('livewire.reporte-cartera-niveles.reporte-cartera-niveles-component', [
            'cuotas' => $cuotas,
            'niveles' => ReporteCarteraNiveles::NIVELES,
            'diasGracia' => $reporte->diasGracia($empresa),
        ]);
    }
}
