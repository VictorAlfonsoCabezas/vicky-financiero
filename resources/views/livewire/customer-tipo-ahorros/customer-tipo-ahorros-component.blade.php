<div class="container-fluid py-3">
    <h1 class="h3 mb-3">Administrar cuentas de clientes</h1>

    @if (session('estadoCuenta'))
        <div class="alert alert-success" role="status">{{ session('estadoCuenta') }}</div>
    @endif

    <div class="card">
        <div class="card-body">
            <div class="row g-3 mb-3">
                <div class="col-md-7">
                    <label for="cuentas-admin-buscar" class="form-label">Buscar cliente o cuenta</label>
                    <input type="search" id="cuentas-admin-buscar" class="form-control"
                        wire:model.debounce.300ms="search" placeholder="Nombre, identificación o número de cuenta">
                </div>
                <div class="col-md-3">
                    <label for="cuentas-admin-estado" class="form-label">Estado</label>
                    <select id="cuentas-admin-estado" class="form-select" wire:model="estado">
                        <option value="">Todos</option>
                        <option value="1">Activas</option>
                        <option value="0">Inactivas</option>
                    </select>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th scope="col">Identificación</th>
                            <th scope="col">Cliente</th>
                            <th scope="col">Tipo de cuenta</th>
                            <th scope="col">Cuenta</th>
                            <th scope="col">Estado</th>
                            <th scope="col">Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($customerTipoAhorros as $cuenta)
                            <tr wire:key="cuenta-admin-{{ $cuenta->id }}">
                                <td>{{ $cuenta->customer->numero_documento }}</td>
                                <td>{{ $cuenta->customer->nombres }} {{ $cuenta->customer->apellidos }}</td>
                                <td>{{ optional($cuenta->tipoAhorros)->name ?? 'Tipo no disponible' }}</td>
                                <td>{{ $cuenta->codigo }}</td>
                                <td>
                                    <span class="badge {{ $cuenta->status ? 'bg-success' : 'bg-secondary' }}">
                                        {{ $cuenta->status ? 'Activa' : 'Inactiva' }}
                                    </span>
                                </td>
                                <td>
                                    <button type="button"
                                        class="btn btn-sm {{ $cuenta->status ? 'btn-outline-danger' : 'btn-outline-success' }}"
                                        wire:click="guardarEstado({{ $cuenta->id }}, {{ $cuenta->status ? 'false' : 'true' }})"
                                        wire:loading.attr="disabled" wire:target="guardarEstado"
                                        aria-label="{{ $cuenta->status ? 'Desactivar' : 'Activar' }} cuenta {{ $cuenta->codigo }}">
                                        {{ $cuenta->status ? 'Desactivar' : 'Activar' }}
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted">No se encontraron cuentas.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $customerTipoAhorros->links() }}
        </div>
    </div>
</div>
