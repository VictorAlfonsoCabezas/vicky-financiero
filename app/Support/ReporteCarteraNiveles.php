<?php

namespace App\Support;

use App\Models\Company;
use App\Models\CreditFolderDetail;
use App\Models\Customer;
use App\Models\InteresFijoParametrizado;
use App\Models\Prestamos;
use App\Models\RecurrenciaPrestamos;
use Carbon\CarbonImmutable;

class ReporteCarteraNiveles
{
    public const NIVELES = [0 => 'Sin mora', 1 => '1–30 días', 2 => '31–60 días', 3 => '61–90 días', 4 => '91 días o más'];

    public function diasGracia(Company $empresa): int
    {
        return max(0, (int) $empresa->dias_gracia);
    }

    public function consulta(Company $empresa, string $desde, string $hasta)
    {
        return CreditFolderDetail::query()
            ->where('company_id', $empresa->id)
            ->where('status', 'PENDIENTE')
            ->whereBetween('date_vencimiento', [$desde, $hasta])
            ->with(['header' => fn ($query) => $query->where('company_id', $empresa->id)])
            ->orderBy('date_vencimiento')
            ->orderBy('id');
    }

    public function calcular($cuotas, Company $empresa, string $hasta): void
    {
        if ($cuotas->isEmpty()) {
            return;
        }

        $corte = CarbonImmutable::parse($hasta)->startOfDay();
        $diasGracia = $this->diasGracia($empresa);
        $cabeceras = $cuotas->pluck('header')->filter();
        $socios = Customer::where('company_id', $empresa->id)
            ->whereIn('id', $cabeceras->pluck('customer_id'))->get()->keyBy('id');

        $reglas = collect();
        $periodos = collect();
        $prestamos = collect();
        if ($empresa->interes_fijo_parametrizado) {
            $reglas = InteresFijoParametrizado::where('status', true)->orderBy('id')->get();
            $prestamos = Prestamos::whereIn('id', $cabeceras->pluck('tipo_prestamo'))->get()->keyBy('id');
            $periodos = RecurrenciaPrestamos::whereIn('id', $prestamos->pluck('periodo_id'))->get()->keyBy('id');
        }

        foreach ($cuotas as $cuota) {
            $cabecera = $cuota->header;
            $socio = $socios->get($cabecera->customer_id ?? '');
            $prestamo = $prestamos->get($cabecera->tipo_prestamo ?? '');
            $periodo = $periodos->get($prestamo->periodo_id ?? '');

            $cuota->customer_id = $cabecera->customer_id ?? null;
            $cuota->nombreCliente = $cabecera->customer_name ?? null;
            $cuota->cedulaCliente = $cabecera->customer_ruc ?? null;
            $cuota->correoCliente = $socio->correo ?? $cabecera->customer_email ?? null;
            $cuota->direccionCliente = $socio->direccion ?? $cabecera->customer_address ?? null;
            $cuota->celularCliente = $socio->telefono ?? $cabecera->customer_phone ?? null;

            $vencimiento = CarbonImmutable::parse($cuota->date_vencimiento)->startOfDay();
            $diasDesdeVencimiento = max(0, $vencimiento->diffInDays($corte, false));
            $cuota->diasGraciaAplicados = min($diasDesdeVencimiento, $diasGracia);
            $cuota->diasInteres = $diasDesdeVencimiento - $cuota->diasGraciaAplicados;
            $cuota->nivelMora = min(4, (int) ceil($cuota->diasInteres / 30));
            $cuota->valorInteres = $this->interes($cuota, $empresa, $reglas, $periodo->code ?? null);
            $cuota->totalCartera = round($cuota->valor_cuota + $cuota->valorInteres, 2);
        }
    }

    private function interes(CreditFolderDetail $cuota, Company $empresa, $reglas, ?string $periodo): float
    {
        if ($cuota->nivelMora === 0) {
            return 0;
        }

        if (!$empresa->interes_fijo_parametrizado) {
            $meses = round($cuota->diasInteres / 30, 2);

            return round($cuota->valor_cuota * $meses * $empresa->porcentaje_mora / 100, 2);
        }

        $regla = $reglas->first(fn ($regla) => $regla->valor_inicio <= $cuota->valor_cuota
            && $regla->valor_fin >= $cuota->valor_cuota);
        $divisor = ['M' => 1, 'S' => 4, 'D' => 24][$periodo] ?? null;

        if (!$regla || !$divisor) {
            return 0;
        }

        $campo = [1 => 'primer_valor', 2 => 'segundo_valor', 3 => 'tercer_valor', 4 => 'cuarto_valor'][$cuota->nivelMora];
        $valor = $regla->{$campo};
        if ($regla->porcentaje) {
            $valor = $cuota->valor_cuota * $valor / 100;
        }

        return round($valor / $divisor, 2);
    }
}
