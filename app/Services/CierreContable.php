<?php

namespace App\Services;

use App\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CierreContable
{
    public function periodos()
    {
        return $this->historial()->whereNull('r.periodo_id');
    }

    public function historial()
    {
        return DB::table('periodos_contables as p')
            ->leftJoin('reversiones_contables as r', 'r.periodo_id', '=', 'p.id')
            ->where('p.company_id', auth()->user()->company_id);
    }

    public function reabrir($id, $motivo)
    {
        $user = auth()->user();
        abort_unless($user->admin || $user->permiso_reabrir_periodo, 403);
        $motivo = is_string($motivo) ? trim($motivo) : '';
        validator(compact('motivo'), ['motivo' => 'required|string|max:1000'], [
            'motivo.required' => 'Escribe el motivo de la reapertura.',
            'motivo.max' => 'El motivo admite hasta 1000 caracteres.',
        ])->validate();

        return DB::transaction(function () use ($user, $id, $motivo) {
            DB::table('company')->where('id', $user->company_id)->lockForUpdate()->first();
            $periodo = $this->historial()->where('id', $id)->first(['id','inicio','fin','reversado_en']);
            abort_unless($periodo, 404);
            $this->exigir(!$periodo->reversado_en, 'Este cierre ya fue reversado.');
            DB::table('reversiones_contables')->insert([
                'periodo_id' => $periodo->id, 'reversado_por' => $user->id,
                'autor_reversion' => trim($user->firstname . ' ' . $user->lastname) ?: $user->username,
                'reversado_en' => now(), 'motivo' => $motivo,
            ]);
            return $this->periodos()->where('inicio', '<=', $periodo->fin)
                ->where('fin', '>=', $periodo->inicio)->pluck('id');
        });
    }

    public function archivo($inicio, $fin, $id = null)
    {
        $consulta = $id ? $this->historial()->where('id', $id) : $this->periodos();
        return $consulta->where(compact('inicio', 'fin'))->first([
            'version', 'reversado_en',
            'id', 'tipo', 'responsable', 'cerrado_en', 'cuentas', 'ingresos', 'gastos', 'resultado',
        ]);
    }

    private function exigir($valido, $mensaje)
    {
        if (!$valido) {
            throw ValidationException::withMessages(['cierre' => $mensaje]);
        }
    }

    private function movimientos($inicio, $fin)
    {
        $empresa = auth()->user()->company_id;
        return DB::table('asientos_header as h')
            ->leftJoin('asientos_detalle as d', function ($join) {
                $join->on('d.asientos_header_id', '=', 'h.id')
                    ->on('d.company_id', '=', 'h.company_id')->where('d.status', 1);
            })
            ->leftJoin('plan_cuentas as p', function ($join) {
                $join->on('p.id', '=', 'd.plan_cuentas_id')->on('p.company_id', '=', 'h.company_id');
            })
            ->where('h.company_id', $empresa)->where('h.status', 1)
            ->whereBetween('h.fecha_contable', [$inicio . ' 00:00:00', $fin . ' 23:59:59']);
    }

    // Acumular en centavos por prefijo del plan, sin sumar dos veces los padres.
    public function calcular($inicio, $fin)
    {
        $planes = DB::table('plan_cuentas')->where('company_id', auth()->user()->company_id)
            ->orderBy('codigo')->get(['id','codigo','nombre','estado_resultados',
                'nivel1','nivel2','nivel3','nivel4','nivel5','nivel6','nivel7']);
        $valores = $this->movimientos($inicio, $fin)->groupBy('p.id')
            ->selectRaw('p.id, ROUND(SUM(CASE WHEN d.debe_haber=1 THEN d.valor ELSE 0 END)*100) debe,
                ROUND(SUM(CASE WHEN d.debe_haber=0 THEN d.valor ELSE 0 END)*100) haber')->get()->keyBy('id');
        $totales = [];
        foreach ($planes as $plan) {
            $valor = $valores->get($plan->id);
            $partes = [];
            for ($i = 1; $i <= 7; $i++) {
                $segmento = $plan->{'nivel'.$i};
                if ($segmento === null || $segmento === '') {
                    break;
                }
                $partes[] = $segmento;
                $clave = implode('.', $partes);
                foreach (['debe', 'haber'] as $lado) {
                    $totales[$clave][$lado] = ($totales[$clave][$lado] ?? 0) + (int) ($valor->$lado ?? 0);
                }
            }
            $plan->nivel = count($partes);
            $plan->clave = implode('.', $partes);
            $plan->orden = implode('.', array_map(fn($n) => sprintf('%010d', $n), $partes));
        }
        $neto = fn($k) => ($totales[$k]['debe'] ?? 0) - ($totales[$k]['haber'] ?? 0);
        $cuentas = ['balance' => [], 'resultados' => []];
        foreach ($planes->sortBy('orden') as $plan) {
            $saldo = $neto($plan->clave);
            $plan->saldo = $plan->estado_resultados ? number_format(abs($saldo) / 100, 2, '.', '') : $saldo / 100;
            $plan->debe = ($totales[$plan->clave]['debe'] ?? 0) / 100;
            $plan->haber = ($totales[$plan->clave]['haber'] ?? 0) / 100;
            unset($plan->orden, $plan->clave);
            $cuentas[$plan->estado_resultados ? 'resultados' : 'balance'][] = $plan;
        }
        $ingresos = abs($neto(5)) / 100;
        $gastos = abs($neto(4)) / 100;
        $resultado = round($ingresos - $gastos, 2);
        $diferencia = $neto(1) + $neto(2) + $neto(3) - (int) round($resultado * 100);
        return (object) compact('cuentas', 'ingresos', 'gastos', 'resultado', 'diferencia');
    }

    public function revisar($inicio, $fin)
    {
        $usuario = auth()->user();
        abort_unless($usuario->admin || $usuario->permiso_cierre_contable, 403);
        validator(compact('inicio', 'fin'), [
            'inicio' => 'required|date_format:Y-m-d',
            'fin' => 'required|date_format:Y-m-d|after_or_equal:inicio|before_or_equal:today',
        ], [
            'fin.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.',
            'fin.before_or_equal' => 'No se pueden cerrar períodos futuros.',
        ])->validate();
        $fecha = CarbonImmutable::parse($inicio);
        $tipo = 'Por rango';
        if ($inicio === $fecha->startOfYear()->toDateString() && $fin === $fecha->endOfYear()->toDateString()) {
            $tipo = 'Anual';
        } elseif ($fecha->day === 1 && $fin === $fecha->endOfMonth()->toDateString()) {
            $tipo = 'Mensual';
        }
        $this->exigir(!$this->periodos()->where('inicio', '<=', $inicio)->where('fin', '>=', $fin)->exists(),
            'El período ya está cerrado.');
        $filas = $this->movimientos($inicio, $fin)->groupBy('h.id')
            ->selectRaw("h.id, ROUND(SUM(CASE WHEN d.debe_haber=1 THEN d.valor ELSE 0 END)*100) debe,
                ROUND(SUM(CASE WHEN d.debe_haber=0 THEN d.valor ELSE 0 END)*100) haber,
                MAX(CASE WHEN p.id IS NULL OR p.nivel1 IS NULL OR d.valor < 0 OR h.detalle_borrador IS NOT NULL
                    OR (COALESCE(h.manual,0)=0 AND h.descripcion LIKE '[PENDIENTE CONTABLE] %') THEN 1 ELSE 0 END) pendiente")
            ->get();
        $asientos = $filas->count();
        $this->exigir($asientos, 'El período no tiene asientos activos.');
        $errores = $filas->filter(fn($f) => $f->pendiente || $f->debe <= 0 || $f->debe != $f->haber);
        $datos = $this->calcular($inicio, $fin);
        $advertencia = '';
        $incidencias = $errores->sortBy('id')->values();
        if ($incidencias->isNotEmpty()) {
            $advertencia = 'Asientos pendientes, descuadrados o con cuentas inválidas (' . $incidencias->count()
                . '): ' . $incidencias->take(12)->pluck('id')->implode(', ')
                . ($incidencias->count() > 12 ? ' y otros.' : '.');
        }
        if ($datos->diferencia !== 0) {
            $mensaje = 'El balance y el resultado no concilian. Diferencia de $ ' . number_format($datos->diferencia / 100, 2);
            $this->exigir($incidencias->isNotEmpty(), $mensaje);
            $advertencia .= ' ' . $mensaje;
        }
        $debe = $filas->sum('debe') / 100;
        $haber = $filas->sum('haber') / 100;
        $version = 1 + (int) $this->historial()->where(compact('inicio','fin'))->max('version');
        $resumen = compact('inicio','fin','tipo','asientos','debe','haber','version') + [
            'ingresos' => $datos->ingresos, 'gastos' => $datos->gastos, 'resultado' => $datos->resultado,
        ];
        $cuentas = json_encode($datos->cuentas, JSON_THROW_ON_ERROR);
        $firma = hash_hmac('sha256', json_encode([$usuario->id, $usuario->company_id, $resumen, $incidencias], JSON_THROW_ON_ERROR) . $cuentas, config('app.key'));
        $aviso = $advertencia ? hash('sha256', $firma) : null;
        return compact('resumen', 'cuentas', 'firma', 'datos', 'advertencia', 'aviso');
    }

    public function cerrar($inicio, $fin, $firma, $observaciones, $avisoAceptado = null)
    {
        return DB::transaction(function () use ($inicio, $fin, $firma, $observaciones, $avisoAceptado) {
            $user = auth()->user();
            DB::table('company')->where('id', $user->company_id)->lockForUpdate()->first();
            $revision = $this->revisar($inicio, $fin);
            $this->exigir(hash_equals($revision['firma'], (string) $firma),
                'Los datos cambiaron. Vuelve a revisar el cierre.');
            if ($revision['aviso']) {
                $this->exigir($revision['aviso'] === $avisoAceptado, 'Debes aceptar la advertencia antes de cerrar.');
                $observaciones = trim('Advertencia aceptada. ' . $revision['advertencia'] . "\n" . $observaciones);
            }
            $fila = $revision['resumen'] + [
                'company_id' => $user->company_id, 'user_id' => $user->id,
                'responsable' => trim($user->firstname . ' ' . $user->lastname) ?: $user->username,
                'cerrado_en' => now(), 'observaciones' => $observaciones,
                'cuentas' => $revision['cuentas'],
            ];
            foreach (['balance','resultados'] as $tipo) {
                $fila['pdf_'.$tipo] = base64_encode($this->pdf($tipo, $inicio, $fin, $revision['datos']));
            }
            return DB::table('periodos_contables')->insertGetId($fila);
        });
    }

    public function pdf($tipo, $inicio, $fin, $datos)
    {
        $company = Company::findOrFail(auth()->user()->company_id);
        if ($company->photo) {
            app(CompanyLogoStorage::class)->resolve($company->photo);
        }
        $path = public_path('uploads/companies/' . $company->photo);
        $vista = $tipo === 'balance' ? 'Pdf_Balance_general' : 'Pdf_Estado_resultados';
        return \PDF::loadView('reportes.'.$vista, [
            'company' => $company,
            'imagen' => base64_encode(file_get_contents(is_file($path) ? $path : public_path('vicky/icono-fondo-blanc.png'))),
            'periodoDesde' => $inicio, 'periodoHasta' => $fin,
            'nombreDocumento' => ($tipo === 'balance' ? 'BALANCE GENERAL' : 'ESTADO DE RESULTADOS') . " $inicio HASTA $fin",
            'planCuentas' => collect($datos->cuentas[$tipo]),
            'totalIngresos' => $datos->ingresos, 'totalGastos' => $datos->gastos,
            'resultadoPeriodo' => $datos->resultado,
        ])->output();
    }
}
