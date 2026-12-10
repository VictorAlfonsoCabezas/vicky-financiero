<?php

namespace App\Http\Livewire\ReporteCarteraNiveles;

use App\Exports\ReporteCarteraNiveles\ReporteCarteranivelesExport;
use App\Models\CarteraGestionCobranza;
use App\Models\Company;
use App\Models\CreditFolderDetail;
use App\Models\Customer;
use App\Models\CustomerParentezco;
use App\Support\ReporteCarteraNiveles;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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

    public $cuotaGestionId;
    public $limiteHistorial = 10;
    public $gestionFecha;
    public $gestionCanal;
    public $gestionResultado;
    public $gestionNota;
    public $gestionCompromiso;
    public $gestionSeguimiento;
    public $gestionGuardada = false;

    protected $listeners = ['cerrarBitacora'];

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

    public function abrirBitacora(int $cuotaId)
    {
        $this->cuotaGestionId = $this->cuotasEmpresa()->findOrFail($cuotaId)->id;
        $this->limiteHistorial = 10;
        $this->reiniciarGestion();
        $this->dispatchBrowserEvent('cartera-bitacora-abrir');
    }

    public function cerrarBitacora()
    {
        $this->cuotaGestionId = null;
        $this->reiniciarGestion();
    }

    public function verMasGestiones()
    {
        $this->limiteHistorial += 10;
    }

    public function guardarGestion()
    {
        $this->gestionGuardada = false;
        $this->gestionNota = trim((string) $this->gestionNota);
        $datos = $this->validate([
            'gestionFecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:' . today()->toDateString()],
            'gestionCanal' => ['required', Rule::in(array_keys(CarteraGestionCobranza::CANALES))],
            'gestionResultado' => ['required', Rule::in(array_keys(CarteraGestionCobranza::RESULTADOS))],
            'gestionNota' => ['required', 'string', 'max:2000'],
            'gestionCompromiso' => ['nullable', 'required_if:gestionResultado,promesa_pago', 'date_format:Y-m-d', 'after_or_equal:gestionFecha'],
            'gestionSeguimiento' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:gestionFecha'],
        ], [], [
            'gestionFecha' => 'fecha de gestión',
            'gestionCanal' => 'canal',
            'gestionResultado' => 'resultado',
            'gestionNota' => 'nota',
            'gestionCompromiso' => 'fecha de compromiso',
            'gestionSeguimiento' => 'fecha de seguimiento',
        ]);

        DB::transaction(function () use ($datos) {
            $cuota = $this->cuotasEmpresa()->lockForUpdate()->findOrFail($this->cuotaGestionId);
            $usuario = Auth::user();

            CarteraGestionCobranza::create([
                'company_id' => $cuota->company_id,
                'credit_folder_detail_id' => $cuota->id,
                'user_id' => $usuario->id,
                'usuario' => trim($usuario->firstname . ' ' . $usuario->lastname) ?: ($usuario->username ?: "Usuario {$usuario->id}"),
                'fecha_gestion' => $datos['gestionFecha'],
                'canal' => $datos['gestionCanal'],
                'resultado' => $datos['gestionResultado'],
                'nota' => $datos['gestionNota'],
                'fecha_compromiso' => $datos['gestionCompromiso'] ?: null,
                'fecha_seguimiento' => $datos['gestionSeguimiento'] ?: null,
            ]);
        });

        $this->reiniciarGestion();
        $this->gestionGuardada = true;
    }

    private function reiniciarGestion()
    {
        $campos = ['gestionCanal', 'gestionResultado', 'gestionNota', 'gestionCompromiso', 'gestionSeguimiento', 'gestionGuardada'];
        $this->reset($campos);
        $this->resetValidation(array_merge($campos, ['gestionFecha']));
        $this->gestionFecha = today()->toDateString();
    }

    private function cuotasEmpresa()
    {
        return CreditFolderDetail::where('company_id', Auth::user()->company_id)
            ->where('status', 'PENDIENTE');
    }

    private function telefonosContacto(?Customer $contacto, ?string $telefonoCredito = null)
    {
        return collect([
            'Principal' => trim($contacto->telefono ?? '') ?: $telefonoCredito,
            'Teléfono 2' => $contacto->telefono_2 ?? null,
            'Teléfono 3' => $contacto->telefono_3 ?? null,
            'Fijo' => $contacto->telefono_fijo ?? null,
        ])->map(fn ($telefono) => trim((string) $telefono))->filter()->unique();
    }

    public function render()
    {
        $empresa = Company::findOrFail(Auth::user()->company_id);
        $reporte = new ReporteCarteraNiveles();
        $ultimaGestion = CarteraGestionCobranza::select('id')
            ->where('company_id', $empresa->id)
            ->whereColumn('credit_folder_detail_id', 'credit_folder_details.id')
            ->masRecientes()->limit(1);
        $cuotas = $reporte->consulta($empresa, $this->desdeAplicado, $this->hastaAplicado)
            ->select('credit_folder_details.*')
            ->addSelect(['ultima_gestion_id' => $ultimaGestion])
            ->with('ultimaGestionCobranza')
            ->paginate(15);
        $reporte->calcular($cuotas->getCollection(), $empresa, $this->hastaAplicado);

        $cuotaGestion = $this->cuotaGestionId
            ? $this->cuotasEmpresa()->with(['header' => fn ($query) => $query->where('company_id', $empresa->id)])
                ->find($this->cuotaGestionId)
            : null;
        $cabeceraGestion = $cuotaGestion->header ?? null;
        $clienteId = $cabeceraGestion->customer_id ?? null;
        $garanteId = $cabeceraGestion->customer_garante_id ?? null;
        $contactosIds = array_filter([$clienteId, $garanteId]);
        $contactos = $contactosIds
            ? Customer::where('company_id', $empresa->id)->whereIn('id', $contactosIds)->get([
                'id', 'nombres', 'apellidos', 'telefono', 'telefono_2', 'telefono_3', 'telefono_fijo',
            ])->keyBy('id')
            : collect();
        $clienteGestion = $contactos->get($clienteId);
        $garanteGestion = $contactos->get($garanteId);
        $nombreGarante = trim(($garanteGestion->nombres ?? '') . ' ' . ($garanteGestion->apellidos ?? ''))
            ?: trim($cabeceraGestion->customer_garante_name ?? '');
        $referenciasCliente = $clienteGestion
            ? CustomerParentezco::where('company_id', $empresa->id)->where('customer_id', $clienteGestion->id)
                ->orderBy('id')->get(['nombres_apellidos', 'celular'])
                ->filter(fn ($referencia) => filled($referencia->celular))
            : collect();
        $historial = $cuotaGestion
            ? CarteraGestionCobranza::where('company_id', $empresa->id)
                ->where('credit_folder_detail_id', $cuotaGestion->id)
                ->masRecientes()->limit($this->limiteHistorial + 1)->get()
            : collect();

        return view('livewire.reporte-cartera-niveles.reporte-cartera-niveles-component', [
            'cuotas' => $cuotas,
            'niveles' => ReporteCarteraNiveles::NIVELES,
            'diasGracia' => $reporte->diasGracia($empresa),
            'cuotaGestion' => $cuotaGestion,
            'nombreClienteGestion' => trim(($clienteGestion->nombres ?? '') . ' ' . ($clienteGestion->apellidos ?? ''))
                ?: ($cabeceraGestion->customer_name ?? null),
            'telefonosCliente' => $this->telefonosContacto($clienteGestion, $cabeceraGestion->customer_phone ?? null),
            'referenciasCliente' => $referenciasCliente,
            'tieneGarante' => (bool) ($garanteId ?: $nombreGarante),
            'nombreGarante' => $nombreGarante,
            'telefonosGarante' => $this->telefonosContacto($garanteGestion),
            'historial' => $historial->take($this->limiteHistorial),
            'hayMasGestiones' => $historial->count() > $this->limiteHistorial,
            'canalesGestion' => CarteraGestionCobranza::CANALES,
            'resultadosGestion' => CarteraGestionCobranza::RESULTADOS,
        ]);
    }
}
