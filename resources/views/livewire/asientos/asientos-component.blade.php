<div class="libro-asientos">
    <section class="panel panel-inverse mb-3">
        <div class="panel-heading">
            <h2 class="panel-title"><i class="fas fa-filter me-2" aria-hidden="true"></i>Filtros de búsqueda</h2>
            <span wire:loading role="status" class="me-2">Actualizando…</span>
            <button type="button" class="btn btn-primary btn-sm" wire:click="abrirModal(0)"
                    data-bs-toggle="modal" data-bs-target="#modalGeneral">
                <i class="fas fa-plus me-1" aria-hidden="true"></i> Asiento manual
            </button>
        </div>
        <div class="panel-body row g-3 mx-0 pt-0">
            <div class="col-6 col-md-4 col-xl-2">
                <label for="fechaInicio" class="form-label">Desde</label>
                <input id="fechaInicio" type="date" class="form-control" wire:model="fechaInicio">
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label for="fechaFin" class="form-label">Hasta</label>
                <input id="fechaFin" type="date" class="form-control" wire:model="fechaFin">
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label for="searchAsiento" class="form-label">N.º de asiento</label>
                <input id="searchAsiento" type="search" class="form-control" placeholder="Ej. 1294" wire:model.debounce.300ms="searchAsiento">
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label for="searchCuenta" class="form-label">Cuenta</label>
                <input id="searchCuenta" type="search" class="form-control" placeholder="Código o nombre" wire:model.debounce.300ms="searchCuenta">
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label for="searchAsientoDescripcion" class="form-label">Descripción</label>
                <input id="searchAsientoDescripcion" type="search" class="form-control" placeholder="Texto u observación" wire:model.debounce.300ms="searchAsientoDescripcion">
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label for="origenAsiento" class="form-label">Origen</label>
                <select class="form-select" wire:model="manual" id="origenAsiento">
                    <option value="">Todos</option>
                    <option value="1">Manual</option>
                    <option value="0">Automático</option>
                </select>
            </div>
        </div>
    </section>

    <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="h5 mb-0">Asientos <span class="badge bg-secondary rounded-pill">{{ $asientosHeader->total() }}</span></h2>
        @if ($asientosHeader->count())
            <span class="text-muted">{{ $asientosHeader->firstItem() }}–{{ $asientosHeader->lastItem() }} de {{ $asientosHeader->total() }}</span>
        @endif
    </div>
    @forelse ($asientosHeader as $a)
        @php
            $debe = (int) round($a->suma_debe * 100);
            $haber = (int) round($a->suma_haber * 100);
            $diferencia = abs($debe - $haber);
            $pendiente = $a->pendiente_contable || $debe <= 0;
            $estado = $diferencia ? 'Descuadrado' : ($pendiente ? 'Pendiente' : 'Cuadrado');
            $tono = $diferencia ? 'error' : ($pendiente ? 'aviso' : 'ok');
        @endphp
        <article class="panel mb-3 registro registro-{{ $tono }}" wire:key="asiento-{{ $a->id }}">
            <header class="d-flex flex-wrap align-items-center gap-2 px-3 py-2 border-bottom">
                <h3 class="h5 mb-0">#{{ $a->id }} · {{ optional($a->concepto)->nombre ?? 'Sin concepto' }}</h3>
                <span class="text-muted">{{ optional(optional($a->concepto)->tipoConcepto)->nombre ?? 'Sin tipo' }}</span>
                <span class="badge bg-light text-dark">{{ $a->manual ? 'Manual' : 'Automático' }}</span>
                <span class="estado">
                    <i class="fas fa-{{ $diferencia ? 'exclamation-triangle' : ($pendiente ? 'clock' : 'check-circle') }} me-1" aria-hidden="true"></i>{{ $estado }}
                </span>
                @if ($diferencia)
                    <strong class="text-danger">Diferencia $ {{ number_format($diferencia / 100, 2) }}</strong>
                @endif
                <div class="d-flex gap-1 ms-auto" role="group" aria-label="Acciones del asiento {{ $a->id }}">
                    <button class="btn btn-default btn-sm" type="button" wire:click="abrirModal({{ $a->id }})"
                            data-bs-toggle="modal" data-bs-target="#modalGeneral" title="Agregar forma de pago" aria-label="Agregar forma de pago">FP</button>
                    <button class="btn btn-default btn-sm" type="button" wire:click="abrirModal({{ $a->id }})"
                            data-bs-toggle="modal" data-bs-target="#modalGeneral" title="Editar asiento" aria-label="Editar asiento"><i class="fas fa-edit"></i></button>
                    <a class="btn btn-default btn-sm" href="{{ url('asientos/comprobante/'.$a->id) }}" title="Imprimir comprobante" aria-label="Imprimir comprobante"><i class="fas fa-print"></i></a>
                    <button type="button" class="btn btn-outline-danger btn-sm ms-1" wire:click="confirmarElminarAsiento({{ $a->id }})"
                            title="Eliminar asiento" aria-label="Eliminar asiento"><i class="fas fa-trash"></i></button>
                </div>
            </header>
            <div class="px-3 py-2">
                <div class="d-flex flex-wrap gap-2">
                    <strong>{{ $a->descripcion }}</strong>
                    <span class="ms-auto text-muted"><i class="far fa-calendar-alt me-1" aria-hidden="true"></i>{{ $a->fecha_contable }}</span>
                </div>
                <div class="text-muted mt-1">{{ $a->observacion ?: 'Sin observación registrada' }}</div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm mb-0 movimientos" aria-label="Detalle del asiento {{ $a->id }}">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">Cuenta contable</th>
                            <th scope="col">Usuario</th>
                            <th scope="col">Fecha contable</th>
                            <th scope="col" class="importe">Debe</th>
                            <th scope="col" class="importe">Haber</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($a->detalles as $det)
                            <tr>
                                <td>
                                    <strong class="me-2">{{ optional($det->planCuentas)->codigo ?? 'Sin cuenta' }}</strong>
                                    {{ optional($det->planCuentas)->nombre ?? 'Cuenta no encontrada' }}
                                    @if (!$det->status)
                                        <span class="badge bg-secondary">Inactivo</span>
                                    @endif
                                </td>
                                <td>{{ optional($det->userCreated)->firstname }} {{ optional($det->userCreated)->lastname }}</td>
                                <td class="text-nowrap">{{ $det->fecha_contable }}</td>
                                <td class="importe">{{ $det->debe_haber ? '$'.number_format($det->valor, 2) : '—' }}</td>
                                <td class="importe">{{ !$det->debe_haber ? '$'.number_format($det->valor, 2) : '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-3">Este asiento aún no tiene movimientos contables.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="3" scope="row">Total del asiento</th>
                            <td class="importe">$ {{ number_format($debe / 100, 2) }}</td>
                            <td class="importe">$ {{ number_format($haber / 100, 2) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </article>
    @empty
        <div class="panel text-center py-5">
            <i class="fas fa-book fa-2x text-muted mb-3" aria-hidden="true"></i>
            <h3 class="h5">No se encontraron asientos</h3>
            <span class="text-muted">Revisa el período o cambia los filtros de búsqueda.</span>
        </div>
    @endforelse
    <div class="mb-3">{{ $asientosHeader->links() }}</div>

    {{-- MODAL CREAR ASIENTO MANUAL --}}
    <div wire:ignore.self class="modal fade" id="modalGeneral" style="display: none;" aria-hidden="true"
        data-bs-backdrop="static" role="dialog">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title">{{ $id_seleccionado ? 'Editar asiento #'.$id_seleccionado : 'Nuevo asiento manual' }}</h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <form wire:submit.prevent="store">
                    <div class="modal-body">
                        @if ($errors->any())
                        <div class="alert alert-warning">
                            <h5>Verifica estas observaciones.</h5>
                            @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                            @endforeach
                        </div>
                        @endif
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label>Fecha contable</label>
                                <input type="datetime-local" class="form-control" placeholder="Fecha Contable"
                                    wire:model="fecha">
                            </div>
                            <div class="col-md-6" style="margin-bottom: 10px;">
                                <label for="conceptoAsiento">Concepto</label> <a href="/conceptos" target="_blank"
                                    style="font-size: 12px;"> Ver</a>
                                <select id="conceptoAsiento" class="form-select" wire:model="concepto_id">
                                    <option> - Seleccione uno - </option>
                                    @foreach ($tipoConceptos as $tipoConcepto)
                                    <optgroup label="{{ $tipoConcepto->nombre }}">
                                        @foreach ($conceptos->where('tipo_concepto_id', $tipoConcepto->id) as $concepto)
                                        <option value="{{ $concepto->id }}">{{ $concepto->nombre }}</option>
                                        @endforeach
                                    </optgroup>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <div class="form-group">
                                    <label>Motivo</label>
                                    <textarea class="form-control" rows="2"
                                        placeholder="Ingrese un motivo para el asiento"
                                        wire:model="descripcion"></textarea>
                                </div>
                            </div>
                        </div>
                        <div class="card border">
                            <div class="card-header">
                                <h3 class="h5 mb-0">Cuentas del asiento</h3>
                            </div>
                            <div class="card-body">
                                <div class="row">

                                    <div class="col-12">
                                        <div class="form-group position-relative">
                                            <div class="input-group mb-2">
                                                <span class="input-group-text"><i class="fas fa-search" aria-hidden="true"></i></span>
                                                <input type="search" wire:model="search" wire:keydown.enter.prevent
                                                    class="form-control" aria-label="Buscar cuenta contable"
                                                    placeholder="Buscar cuenta por código o nombre">
                                            </div>
                                            @if(!empty($search))
                                            <div class="card card-widget widget-user-2 position-absolute w-100 bg-white shadow"
                                                style="z-index: 1000; top: 100%; left: 0; right: 0; max-height: 300px; overflow-y: auto; border: 1px solid #ddd; border-top: none;">
                                                <div class="card-footer p-0">
                                                    <ul class="nav flex-column nav-pills">
                                                        @forelse ($planCuentasBuscador as $key => $plan)
                                                        <li class="nav-item">
                                                            <a wire:click="agregarCuenta({{ $plan->id }});"
                                                                class="nav-link">
                                                                {{ $plan->nombre }} <span
                                                                    class="float-end badge bg-primary">{{ $plan->codigo }}</span>
                                                            </a>
                                                        </li>
                                                        @empty
                                                        <li class="nav-item">
                                                            No hay resultados
                                                        </li>
                                                        @endforelse
                                                    </ul>
                                                </div>
                                            </div>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="table-responsive">
                                    <table class="table table-hover mb-0">
                                        <thead>
                                            <tr>
                                                <th>Cuenta</th>
                                                <th>Opción</th>
                                                <th>Centro de costos</th>
                                                <th>Debe</th>
                                                <th>Haber</th>
                                                <th>Acción</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse ($this->asientos as $key => $asi)
                                            <tr>
                                                <td><b>{{ $asi['cuenta_codigo'] }}</b> {{ $asi['cuenta_nombre'] }}
                                                </td>
                                                <td>
                                                    @if ($asi['debe_haber'])
                                                    <div class="form-group">
                                                        <div class="form-check form-switch">
                                                            <input type="checkbox" class="form-check-input"
                                                                id="customSwitch{{ $key }}" checked
                                                                wire:click="actualizarDebHaber({{ $key }})">
                                                            <label class="form-check-label"
                                                                for="customSwitch{{ $key }}">Debe</label>
                                                        </div>
                                                    </div>
                                                    @else
                                                    <div class="form-group">
                                                        <div class="form-check form-switch">
                                                            <input type="checkbox" class="form-check-input"
                                                                id="customSwitch{{ $key }}"
                                                                wire:click="actualizarDebHaber({{ $key }})">
                                                            <label class="form-check-label"
                                                                for="customSwitch{{ $key }}">Haber</label>
                                                        </div>
                                                    </div>
                                                    @endif
                                                </td>
                                                <td>
                                                    <select class="form-select form-select-sm" id="centro-{{ $key }}"
                                                        wire:change="actualizarCentro({{ $key }}, $event.target.value)">
                                                        <option value="0" {{ $asi['sedes_centro_costos'] == 0 ? 'selected' : '' }}>
                                                            Ninguno</option>
                                                        @foreach ($sedes as $se)
                                                        <optgroup label="{{ $se->name }}">
                                                            @foreach ($centro_costos->where('sede_id', $se->id) as $sedeCentro)
                                                            <option value="{{ $sedeCentro->id }}" {{ $asi['sedes_centro_costos'] == $sedeCentro->id ? 'selected' : '' }}>
                                                                <b>{{ optional($sedeCentro->sede)->name ?? 'Sin sede' }}</b> -
                                                                {{ optional($sedeCentro->centroCostos)->name ?? 'Sin centro de costos' }}
                                                            </option>
                                                            @endforeach
                                                        </optgroup>
                                                        @endforeach
                                                    </select>
                                                </td>
                                                <td style="width: 40px;">
                                                    <input class="form-control form-control-sm" type="number"
                                                        step="0.02" placeholder="0.00" id="debe-{{ $key }}"
                                                        value="{{ $asi['debe'] }}"
                                                        wire:change="actualizarValores({{ $key }}, $event.target.value)"
                                                        aria-label="Importe"
                                                        {{ $asi['debe_haber'] ? '' : 'disabled' }}>
                                                </td>
                                                <td style="width: 40px;">
                                                    <input class="form-control form-control-sm" type="number"
                                                        step="0.02" placeholder="0.00" id="haber-{{ $key }}"
                                                        value="{{ $asi['haber'] }}"
                                                        wire:change="actualizarValores({{ $key }}, $event.target.value)"
                                                        aria-label="Importe"
                                                        {{ $asi['debe_haber'] ? 'disabled' : '' }}>
                                                </td>
                                                <td class="text-center">
                                                    <a class="ms-2 text-primary"
                                                        wire:click="elminarCuenta({{ $key }})"><i
                                                            class="fa fa-trash"></i></a>
                                                </td>
                                            </tr>
                                            @empty
                                            <tr>
                                                <td class="text-center" colspan="6">Sin cuentas</td>
                                            </tr>
                                            @endforelse

                                        </tbody>
                                    </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer justify-content-between">
                        <button type="button" class="btn btn-default" data-bs-dismiss="modal">Cerrar</button>
                        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="store">Guardar asiento</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<script>
    document.addEventListener('livewire:load', function() {
        Livewire.on('selectoresCargar', function() {
            $('.selector').select2({
                theme: "bootstrap4",
                dropdownDirection: 'bottom'
            }).on('change', function(e) {
                Livewire.emit('cuenta_id', e.target.value);
            });
            /*$('.selectorConceptos').select2({
                theme: "bootstrap4",
                dropdownDirection: 'bottom'
            }).on('change', function(e) {
                Livewire.emit('concepto_id', e.target.value);
            });*/
        });
    });

    window.addEventListener('notificarEliminar', function(event) {
        var id = event.detail.id;
        console.log(id, event);
        Swal.fire({
            title: 'Confirmar Eliminación',
            text: '¿Estás seguro de que deseas eliminar este Asiento?',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Aceptar',
            cancelButtonText: 'Cancelar'
        }).then((result) => {
            if (result.value) {
                Livewire.emit('elminarAsiento', id);
            }
        });
    });
</script>
