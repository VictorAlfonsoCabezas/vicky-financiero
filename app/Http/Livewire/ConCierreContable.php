<?php

namespace App\Http\Livewire;

use App\Services\CierreContable;
use Carbon\CarbonImmutable;

trait ConCierreContable
{
    public $revision;
    public $firmaCierre;
    public $avisoAceptado;
    public $observacionesCierre = '';
    public $cierreDesde;
    public $cierreHasta;
    public $archivoId;

    private function cargarPeriodo()
    {
        if (request()->filled('cierre')) {
            $this->archivoId = (int) request('cierre');
            $fila = app(CierreContable::class)->historial()->where('id', $this->archivoId)->first(['inicio','fin']);
            abort_unless($fila, 404);
            $this->fechaInicio = $fila->inicio;
            $this->fechaFin = $fila->fin;
        }
    }

    private function actualizarPeriodo($campo)
    {
        if (!in_array($campo, ['fechaInicio', 'fechaFin', 'filtroSaldo'], true)) {
            return false;
        }
        if ($campo !== 'filtroSaldo') {
            $this->archivoId = null;
        }
        $this->resetPage();
        return true;
    }

    public function consultarSaldosActuales()
    {
        $this->updated('fechaInicio');
    }

    public function abrirCierre()
    {
        abort_unless(auth()->user()->admin || auth()->user()->permiso_cierre_contable, 403);
        $this->editarFechasCierre();
        $this->observacionesCierre = '';
        $this->cierreDesde = $this->fechaInicio;
        $this->cierreHasta = $this->fechaFin;
        $this->dispatchBrowserEvent('abrir-cierre-contable');
    }

    public function editarFechasCierre()
    {
        $this->revision = null;
        $this->firmaCierre = null;
        $this->avisoAceptado = null;
        $this->resetErrorBag();
    }

    public function periodoAnterior($tipo)
    {
        $this->editarFechasCierre();
        $hoy = CarbonImmutable::today();
        $fin = ($tipo === 'anual' ? $hoy->startOfYear() : $hoy->startOfMonth())->subDay();
        $this->cierreDesde = ($tipo === 'anual' ? $fin->startOfYear() : $fin->startOfMonth())->toDateString();
        $this->cierreHasta = $fin->toDateString();
    }

    public function revisarCierre($aviso = null)
    {
        $this->editarFechasCierre();
        $this->validate([
            'cierreDesde' => 'required|date_format:Y-m-d',
            'cierreHasta' => 'required|date_format:Y-m-d|after_or_equal:cierreDesde|before_or_equal:today',
        ], [
            'cierreDesde.required' => 'Selecciona la fecha inicial.',
            'cierreHasta.required' => 'Selecciona la fecha final.',
            'cierreHasta.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.',
            'cierreHasta.before_or_equal' => 'La fecha final no puede ser futura.',
        ]);
        $revision = app(CierreContable::class)->revisar($this->cierreDesde, $this->cierreHasta);
        if ($revision['aviso'] && $revision['aviso'] !== $aviso) {
            $this->dispatchBrowserEvent('advertencia-cierre', [
                'mensaje' => $revision['advertencia'],
                'aviso' => $revision['aviso'],
            ]);
            return;
        }
        $this->avisoAceptado = $revision['aviso'];
        $this->revision = $revision['resumen'] + ['advertencia' => $revision['advertencia']];
        $this->firmaCierre = $revision['firma'];
    }

    public function confirmarCierre()
    {
        $this->validate(['observacionesCierre' => 'nullable|string|max:1000','firmaCierre' => 'required|string|size:64']);
        app(CierreContable::class)->cerrar($this->cierreDesde, $this->cierreHasta, $this->firmaCierre, $this->observacionesCierre, $this->avisoAceptado);
        $this->fechaInicio = $this->cierreDesde;
        $this->fechaFin = $this->cierreHasta;
        $this->updated('fechaInicio');
        $this->editarFechasCierre();
        $this->dispatchBrowserEvent('ocultar-cierre-contable');
    }

    private function leerReporte()
    {
        $servicio = app(CierreContable::class);
        $archivo = $servicio->archivo($this->fechaInicio, $this->fechaFin, $this->archivoId);
        if ($archivo) {
            $archivo->cuentas = (array) json_decode($archivo->cuentas, false, 512, JSON_THROW_ON_ERROR);
        }
        $datos = $archivo ?: $servicio->calcular($this->fechaInicio, $this->fechaFin);
        $filas = collect($datos->cuentas[self::REPORTE]);
        if ($this->filtroSaldo === 'diferente-de-cero') {
            $filas = $filas->filter(fn($fila) => (float) $fila->saldo !== 0.0);
        }
        $datos->cuentas[self::REPORTE] = $filas->values()->all();
        $bloqueado = $archivo || $servicio->periodos()->where('inicio', '<=', $this->fechaInicio)
            ->where('fin', '>=', $this->fechaFin)->exists();
        return [$archivo, $datos, $filas, $bloqueado];
    }

    public function generarPdf()
    {
        [$archivo, $datos] = $this->leerReporte();
        $servicio = app(CierreContable::class);
        $pdf = $archivo
            ? base64_decode($servicio->historial()->where('id', $archivo->id)->value('pdf_'.self::REPORTE))
            : $servicio->pdf(self::REPORTE, $this->fechaInicio, $this->fechaFin, $datos);
        return response()->streamDownload(function () use ($pdf) {
            echo $pdf;
        }, self::REPORTE . "-{$this->fechaInicio}-{$this->fechaFin}.pdf");
    }
}
