<div id="usuarios-clientes">
    <section class="panel panel-inverse">
        <div class="panel-heading">
            <h2 class="panel-title"><i class="fas fa-users me-2" aria-hidden="true"></i>Clientes
                <span class="badge bg-primary ms-1">{{ $customer->total() }}</span>
            </h2>
            <span role="status" wire:loading>Actualizando…</span>
        </div>
        <div class="panel-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-6 col-xl-7">
                    <label class="form-label" for="buscarCliente">Buscar cliente</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-search" aria-hidden="true"></i></span>
                        <input class="form-control" type="search" id="buscarCliente" wire:model.debounce.300ms="search"
                            placeholder="Nombres, apellidos o número de documento">
                    </div>
                </div>
                <div class="col-md">
                    <label class="form-label" for="estadoUsuario">Asignación de usuario</label>
                    <select class="form-select" id="estadoUsuario" wire:model="opcion">
                        <option value="0">Todos los clientes</option>
                        <option value="1">Con usuario</option>
                        <option value="2">Sin usuario</option>
                    </select>
                </div>
                <div class="col-md-auto">
                    <button type="button" class="btn btn-default w-100" wire:click="limpiarFiltros">
                        <i class="fas fa-undo me-1" aria-hidden="true"></i> Limpiar filtros
                    </button>
                </div>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle text-nowrap mb-0">
                <thead>
                    <tr>
                        <th class="ps-3">Cliente</th>
                        <th>Documento</th>
                        <th>Usuario</th>
                        <th class="text-end pe-3">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($customer as $cli)
                    <tr wire:key="cliente-{{ $cli->id }}">
                        <td class="ps-3">
                            <div class="fw-bold">{{ $cli->apellidos }} {{ $cli->nombres }}</div>
                            <small class="text-muted">ID {{ $cli->id }}</small>
                        </td>
                        <td>{{ $cli->numero_documento }}</td>
                        <td>
                            @if (is_null($cli->user_id))
                                <span class="badge rounded-pill bg-secondary">Sin asignar</span>
                            @else
                                <span class="badge rounded-pill bg-success">Asignado</span>
                            @endif
                        </td>
                        <td class="text-end pe-3">
                            @if (is_null($cli->user_id))
                            <button type="button" class="btn btn-primary btn-sm" wire:loading.attr="disabled"
                                wire:click="cargarDatosModal({{ $cli->id }})">
                                <i class="fas fa-user-plus me-1" aria-hidden="true"></i> Crear usuario
                            </button>
                            @else
                            <button type="button" class="btn btn-outline-success btn-sm" wire:loading.attr="disabled"
                                data-restablecer="{{ $cli->nombres }} {{ $cli->apellidos }}"
                                data-cliente-id="{{ $cli->id }}">
                                <i class="fab fa-whatsapp me-1" aria-hidden="true"></i> Restablecer clave
                            </button>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="4" class="text-center text-muted py-5">No se encontraron clientes con estos filtros.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($customer->total())
        <div class="panel-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span>{{ $customer->firstItem() }}–{{ $customer->lastItem() }} de {{ $customer->total() }} clientes</span>
            <div class="overflow-auto">{{ $customer->links() }}</div>
        </div>
        @endif
    </section>

    <div wire:ignore.self class="modal fade" id="modalGeneral" tabindex="-1" aria-labelledby="tituloUsuario" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" wire:submit.prevent="guardarUsuario">
                <div class="modal-header">
                    <h2 class="modal-title h5" id="tituloUsuario">Crear usuario</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="fw-bold"><i class="fas fa-user me-2 text-primary" aria-hidden="true"></i>{{ $clienteSeleccionado }}</p>
                    <div class="mb-3">
                        <label for="usuario" class="form-label">Nombre de usuario</label>
                        <input id="usuario" class="form-control @error('usuario') is-invalid @enderror"
                            wire:model.defer="usuario" autocomplete="off" required>
                        @error('usuario') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <label for="clave" class="form-label">Clave inicial</label>
                    <input type="password" id="clave" class="form-control @error('clave') is-invalid @enderror"
                        wire:model.defer="clave" autocomplete="new-password" required>
                    @error('clave') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <div class="form-text">Se completa con el número de documento. Puedes cambiarla antes de guardar.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">
                        <span wire:loading wire:target="guardarUsuario" class="spinner-border spinner-border-sm me-1"></span>
                        Crear usuario
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
