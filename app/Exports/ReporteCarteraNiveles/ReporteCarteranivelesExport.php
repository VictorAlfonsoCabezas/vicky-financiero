<?php

namespace App\Exports\ReporteCarteraNiveles;

use App\Models\Company;
use App\Support\ReporteCarteraNiveles;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;

class ReporteCarteranivelesExport implements FromView
{
    private $empresa;
    private $desde;
    private $hasta;

    public function __construct(Company $empresa, string $desde, string $hasta)
    {
        $this->empresa = $empresa;
        $this->desde = $desde;
        $this->hasta = $hasta;
    }

    public function view(): View
    {
        $reporte = new ReporteCarteraNiveles();
        $cuotas = $reporte->consulta($this->empresa, $this->desde, $this->hasta)->get();
        $reporte->calcular($cuotas, $this->empresa, $this->hasta);

        return view('reportes.reporte-cartera-niveles', [
            'company' => $this->empresa,
            'desde' => $this->desde,
            'hasta' => $this->hasta,
            'cuotas' => $cuotas,
            'niveles' => ReporteCarteraNiveles::NIVELES,
            'diasGracia' => $reporte->diasGracia($this->empresa),
        ]);
    }
}
