<?php

namespace App\Http\Livewire\Bancos;

use App\Models\Bancos;
use App\Models\PlanCuentas;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Models\TipoCuenta;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class BancosComponent extends Component
{
    use WithPagination;
    protected $paginationTheme = 'bootstrap';

    public $id_seleccionado = 0;
    public $nombre = '';
    public $descripcion = '';
    public $numero_cuenta = '';
    public $tipo_cuenta_id = '';
    public $tipoCuentas = [];
    public $cuentaContableId = '';
    public $buscar = '';
    public $estado = '';

    public function updatingBuscar()
    {
        $this->resetPage();
    }

    public function updatingEstado()
    {
        $this->resetPage();
    }

    public function abrirModal($id)
    {
        $this->id_seleccionado = 0;
        $this->limpiarFormulario();
        $this->dispatchBrowserEvent('openModal');
    }

    private function limpiarFormulario()
    {
        $this->reset(['nombre', 'descripcion', 'numero_cuenta', 'tipo_cuenta_id', 'cuentaContableId']);
        $this->resetErrorBag();
        $this->resetValidation();
    }

    public function storeBancos()
    {
        $this->validate();
        DB::transaction(function () {
            $empresa = Auth::user()->company_id;
            $banco = $this->id_seleccionado
                ? Bancos::where('company_id', $empresa)->lockForUpdate()->findOrFail($this->id_seleccionado)
                : new Bancos();
            $cuenta = null;
            if ($this->cuentaContableId) {
                $cuenta = PlanCuentas::deMovimiento($empresa)->bancarias()->lockForUpdate()->find($this->cuentaContableId);
                if (!$cuenta || ($cuenta->banco_id && $cuenta->banco_id != $banco->id)) {
                    throw ValidationException::withMessages(['cuentaContableId' => 'Seleccione una cuenta bancaria activa y disponible.']);
                }
            }
            if (!$banco->exists) {
                $banco->fecha_creacion = now();
            }
            $banco->company_id = $empresa;
            $banco->tipo_cuenta_id = $this->tipo_cuenta_id;
            $banco->nombre = $this->nombre;
            $banco->descripcion = $this->descripcion;
            $banco->numero_cuenta = $this->numero_cuenta;
            $banco->save();

            if (!$cuenta) {
                // Solo desvincular si el formulario pudo mostrar una cuenta única.
                $actuales = PlanCuentas::deMovimiento($empresa)->bancarias()
                    ->where('banco_id', $banco->id)->lockForUpdate()->get();
                if ($actuales->count() === 1) {
                    $actuales->first()->update(['banco_id' => null]);
                }
                return;
            }
            PlanCuentas::where('company_id', $empresa)->bancarias()->where('banco_id', $banco->id)
                ->where('id', '!=', $cuenta->id)->update(['banco_id' => null]);
            $cuenta->banco_id = $banco->id;
            $cuenta->save();
        });
        $this->dispatchBrowserEvent('closeModal');
        session()->flash('bancoGuardado', 'Banco guardado correctamente.');
    }

    public function borrarBancos($id)
    {
        Bancos::where('company_id', Auth::user()->company_id)->findOrFail($id)->delete();
        $this->resetPage();
    }

    public function editarBancos($id)
    {
        $this->limpiarFormulario();
        $this->id_seleccionado = $id;
        $bancos = Bancos::where('company_id', Auth::user()->company_id)->findOrFail($id);
        $cuentas = PlanCuentas::deMovimiento($bancos->company_id)->bancarias()->where('banco_id', $id)->pluck('id');
        $this->cuentaContableId = $cuentas->count() === 1 ? $cuentas->first() : '';
        $this->tipo_cuenta_id = $bancos->tipo_cuenta_id;
        $this->nombre = $bancos->nombre;
        $this->descripcion = $bancos->descripcion;
        $this->numero_cuenta = $bancos->numero_cuenta;
        $this->dispatchBrowserEvent('openModal');
    }

    protected $rules = [
        'nombre' => 'required',
        'cuentaContableId' => 'nullable|integer|min:1',
    ];


    public function cambioEstado($id)
    {
        $bancos = Bancos::where('company_id', Auth::user()->company_id)->findOrFail($id);
        $bancos->status = ($bancos->status) ? false : true;
        $bancos->save();
        if ($this->estado !== '') $this->resetPage();
    }

    public function mount()
    {
        $tipoCuenta = TipoCuenta::where('company_id', Auth::user()->company_id)->get()->toArray();
        $this->tipoCuentas = $tipoCuenta;
    }

    public function render()
    {
        $empresa = Auth::user()->company_id;
        $planes = PlanCuentas::deMovimiento($empresa)->bancarias();
        $consulta = Bancos::where('company_id', $empresa);
        if (in_array($this->estado, ['0', '1'], true)) {
            $consulta->where('status', $this->estado);
        }
        if (trim($this->buscar) !== '') {
            $texto = '%' . trim($this->buscar) . '%';
            $coincidencias = (clone $planes)->select('banco_id')->where(function ($query) use ($texto) {
                $query->where('codigo', 'like', $texto)->orWhere('nombre', 'like', $texto);
            });
            $consulta->where(function ($query) use ($texto, $coincidencias) {
                $query->where('nombre', 'like', $texto)->orWhere('numero_cuenta', 'like', $texto)
                    ->orWhereIn('id', $coincidencias);
            });
        }
        $bancos = $consulta->orderBy('nombre')->orderBy('id')->paginate(10);
        $vinculos = (clone $planes)->whereIn('banco_id', $bancos->pluck('id'))->get()->groupBy('banco_id');
        $cuentas = $planes
            ->where(function ($query) {
                $query->whereNull('banco_id')->orWhere('banco_id', 0)->orWhere('banco_id', $this->id_seleccionado);
            })->orderBy('codigo')->get();
        return view('livewire.bancos.bancos-component', compact('bancos', 'cuentas', 'vinculos'));
    }
}
