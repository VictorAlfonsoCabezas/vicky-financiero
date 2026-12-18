<div>
    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
        <h1 class="page-header mb-0">Bancos</h1>
        <button type="button" class="btn btn-primary" wire:click="abrirModal(0)" wire:loading.attr="disabled">
            <i class="fa fa-plus me-1"></i> Nuevo banco
        </button>
    </div>
    @if (session('bancoGuardado'))
        <div class="alert alert-success" role="status">{{ session('bancoGuardado') }}</div>
    @endif
    <section class="panel panel-inverse">
        <div class="panel-heading">
            <h2 class="panel-title">Cuentas bancarias</h2>
            <span class="badge bg-primary rounded-pill">{{ $bancos->total() }}</span>
        </div>
        <div class="panel-body">
            <div class="row g-2 align-items-center">
                <div class="col-md-7 col-xl-5">
                    <div class="input-group">
                        <span class="input-group-text"><i class="fa fa-search"></i></span>
                        <input class="form-control" type="search" wire:model.debounce.350ms="buscar"
                               aria-label="Buscar banco" placeholder="Banco, número de cuenta o cuenta contable">
                    </div>
                </div>
                <div class="col-md-5 col-xl-3 ms-auto">
                    <select class="form-select" wire:model="estado" aria-label="Filtrar por estado">
                        <option value="">Todos los estados</option>
                        <option value="1">Activos</option>
                        <option value="0">Inactivos</option>
                    </select>
                </div>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover bancos-lista mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Banco</th>
                        <th>Cuenta bancaria</th>
                        <th>Cuenta contable</th>
                        <th>Estado</th>
                        <th class="text-end pe-3">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($bancos as $ban)
                        @php
                            $planes = $vinculos->get($ban->id, collect());
                            $tipo = collect($tipoCuentas)->firstWhere('id', $ban->tipo_cuenta_id);
                        @endphp
                        <tr wire:key="banco-{{ $ban->id }}">
                            <td class="ps-md-3">
                                <div class="d-flex gap-2 align-items-center">
                                    <span class="banco-icono rounded d-flex align-items-center justify-content-center flex-shrink-0 text-primary">
                                        <i class="fas fa-university"></i>
                                    </span>
                                    <div>
                                        <strong>{{ $ban->nombre }}</strong>
                                        <small class="d-block text-muted">#{{ $ban->id }} @if ($ban->descripcion) · {{ $ban->descripcion }} @endif</small>
                                    </div>
                                </div>
                            </td>
                            <td data-label="Cuenta bancaria">
                                <span class="fw-semibold">{{ $ban->numero_cuenta ?: 'Sin número' }}</span>
                                <small class="d-block text-muted">{{ $tipo['nombre'] ?? '' }}</small>
                            </td>
                            <td data-label="Cuenta contable">
                                @if ($planes->count() === 1)
                                    <span class="fw-bold text-primary">{{ $planes->first()->codigo }}</span>
                                    <small class="d-block text-muted">{{ $planes->first()->nombre }}</small>
                                @else
                                    <span class="badge bg-warning text-dark">{{ $planes->isEmpty() ? 'Sin vincular' : 'Revisar vínculos' }}</span>
                                @endif
                            </td>
                            <td class="banco-estado">
                                <button type="button" wire:click="cambioEstado({{ $ban->id }})" wire:loading.attr="disabled"
                                        class="btn btn-sm rounded-pill {{ $ban->status ? 'btn-outline-success' : 'btn-outline-secondary' }}"
                                        title="{{ $ban->status ? 'Desactivar' : 'Activar' }} banco">
                                    <i class="fas fa-toggle-{{ $ban->status ? 'on' : 'off' }} me-1"></i>{{ $ban->status ? 'Activo' : 'Inactivo' }}
                                </button>
                            </td>
                            <td class="banco-acciones text-end text-nowrap pe-md-3">
                                <button type="button" class="btn btn-sm btn-default" wire:click="editarBancos({{ $ban->id }})"
                                        wire:loading.attr="disabled" aria-label="Editar {{ $ban->nombre }}" title="Editar">
                                    <i class="fa fa-pen"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger" title="Eliminar" aria-label="Eliminar {{ $ban->nombre }}"
                                        wire:loading.attr="disabled" onclick="if (confirm('¿Eliminar este banco? Esta acción no se puede deshacer.')) @this.call('borrarBancos', {{ $ban->id }})">
                                    <i class="fa fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-5">No se encontraron bancos.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="panel-footer d-flex flex-wrap gap-2 align-items-center justify-content-between">
            <span class="text-muted">{{ $bancos->firstItem() ?? 0 }}–{{ $bancos->lastItem() ?? 0 }} de {{ $bancos->total() }} registros</span>
            {{ $bancos->links() }}
        </div>
    </section>

    <div wire:ignore.self class="modal fade" id="modalGeneral" tabindex="-1" aria-labelledby="tituloBanco" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <form class="modal-content" wire:submit.prevent="storeBancos">
                <div class="modal-header">
                    <h4 class="modal-title" id="tituloBanco">{{ $id_seleccionado ? 'Editar banco' : 'Nuevo banco' }}</h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-4">
                    <h5 class="mb-3">Datos bancarios</h5>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="nombreBanco">Nombre del banco *</label>
                            <input id="nombreBanco" class="form-control" wire:model.defer="nombre" required>
                            @error('nombre') <div class="text-danger">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="descripcionBanco">Descripción</label>
                            <input id="descripcionBanco" class="form-control" wire:model.defer="descripcion">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="tipoBanco">Tipo de cuenta</label>
                            <select id="tipoBanco" class="form-select" wire:model.defer="tipo_cuenta_id">
                                <option value="">Seleccione un tipo</option>
                                @foreach ($tipoCuentas as $tipo)
                                    <option value="{{ $tipo['id'] }}">{{ $tipo['nombre'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="numeroBanco">Número de cuenta</label>
                            <input id="numeroBanco" class="form-control" wire:model.defer="numero_cuenta">
                        </div>
                    </div>
                    <div class="border-top mt-4 pt-3">
                        <h5 class="mb-3">Vinculación contable</h5>
                        <label class="form-label" for="cuentaContableId">Cuenta contable bancaria *</label>
                        <select class="form-select" id="cuentaContableId" wire:model.defer="cuentaContableId" required>
                            <option value="">Seleccione una cuenta</option>
                            @foreach ($cuentas as $cuenta)
                                <option value="{{ $cuenta->id }}">{{ $cuenta->codigo }} · {{ $cuenta->nombre }}</option>
                            @endforeach
                        </select>
                        @error('cuentaContableId') <div class="text-danger">{{ $message }}</div> @enderror
                        <div class="form-text">Para desembolsar créditos, incluya esta cuenta en el Haber de ENTREGA DE CRÉDITO.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">
                        <i class="fa fa-save me-1"></i> {{ $id_seleccionado ? 'Guardar cambios' : 'Guardar banco' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
