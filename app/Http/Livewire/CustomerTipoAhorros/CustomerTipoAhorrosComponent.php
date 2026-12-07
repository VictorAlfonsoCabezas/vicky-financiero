<?php

namespace App\Http\Livewire\CustomerTipoAhorros;

use App\Models\CustomerTipoAhorros;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class CustomerTipoAhorrosComponent extends Component
{
    use WithPagination;
    protected $paginationTheme = 'bootstrap';
    public $search = '';
    public $estado = '';

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function updatingEstado()
    {
        $this->resetPage();
    }

    public function guardarEstado($id, bool $activo)
    {
        $cuenta = CustomerTipoAhorros::where('company_id', $this->companyId())->findOrFail($id);
        $cuenta->status = $activo;
        $cuenta->save();

        if ($this->estado !== '') {
            $this->resetPage();
        }

        session()->flash('estadoCuenta', $activo ? 'Cuenta activada.' : 'Cuenta desactivada.');
    }

    public function render()
    {
        $companyId = $this->companyId();
        $cuentas = CustomerTipoAhorros::query()
            ->where('company_id', $companyId)
            ->whereHas('customer', function ($query) use ($companyId) {
                $query->where('company_id', $companyId);
            })
            ->with(['customer', 'tipoAhorros']);

        foreach (preg_split('/\s+/u', trim($this->search), -1, PREG_SPLIT_NO_EMPTY) as $termino) {
            $buscar = '%' . $termino . '%';
            $cuentas->where(function ($query) use ($buscar) {
                $query->where('codigo', 'like', $buscar)
                    ->orWhereHas('customer', function ($cliente) use ($buscar) {
                        $cliente->where('numero_documento', 'like', $buscar)
                            ->orWhere('nombres', 'like', $buscar)
                            ->orWhere('apellidos', 'like', $buscar);
                    });
            });
        }

        if (in_array($this->estado, ['0', '1'], true)) {
            $cuentas->where('status', (int) $this->estado);
        }

        $customerTipoAhorros = $cuentas->orderByDesc('id')
            ->paginate(10);

        return view('livewire.customer-tipo-ahorros.customer-tipo-ahorros-component', compact('customerTipoAhorros'));
    }

    private function companyId()
    {
        $user = Auth::user();
        abort_unless($user && $user->admin && $user->company_id, 403);

        return $user->company_id;
    }
}
