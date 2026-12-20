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
            $borrador = $a->lineasBorrador();
            $lineas = $borrador->isNotEmpty() ? $borrador : $a->detalles;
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
                    @if ($a->cerrado)
                        <span class="badge bg-secondary align-self-center"><i class="fa fa-lock"></i> Período cerrado</span>
                    @else
                    @if (!$a->manual && $a->pendiente_contable && $a->detalles->isEmpty() && strpos($a->descripcion, 'credit_folder_details_id') !== false)
                        <button type="button" class="btn btn-warning btn-sm" wire:click="revisarDebito({{ $a->id }})" wire:loading.attr="disabled">
                            <i class="fas fa-search me-1" aria-hidden="true"></i>Revisar débito
                        </button>
                    @endif
                    <button class="btn btn-default btn-sm" type="button" wire:click="abrirModal({{ $a->id }})"
                            data-bs-toggle="modal" data-bs-target="#modalGeneral" title="Agregar forma de pago" aria-label="Agregar forma de pago">FP</button>
                    <button class="btn btn-default btn-sm" type="button" wire:click="abrirModal({{ $a->id }})"
                            data-bs-toggle="modal" data-bs-target="#modalGeneral" title="Editar asiento" aria-label="Editar asiento"><i class="fas fa-edit"></i></button>
                    <button type="button" class="btn btn-outline-danger btn-sm ms-1" wire:click="confirmarElminarAsiento({{ $a->id }})"
                            title="Eliminar asiento" aria-label="Eliminar asiento"><i class="fas fa-trash"></i></button>
                    @endif
                    <a class="btn btn-default btn-sm" href="{{ url('asientos/comprobante/'.$a->id) }}" title="Imprimir comprobante" aria-label="Imprimir comprobante"><i class="fas fa-print"></i></a>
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
                        @forelse ($lineas as $det)
                            <tr>
                                <td>
                                    <strong class="me-2">{{ optional($det->planCuentas)->codigo ?? 'Sin cuenta' }}</strong>
                                    {{ optional($det->planCuentas)->nombre ?? 'Cuenta no encontrada' }}
                                    @if (!$det->status)
                                        <span class="badge bg-secondary">{{ $borrador->isNotEmpty() ? 'Borrador' : 'Inactivo' }}</span>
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
                        @if ($borrador->isNotEmpty())
                            <tr>
                                <th colspan="3">Total del borrador · Sin contabilizar</th>
                                <td class="importe">$ {{ number_format($borrador->where('debe_haber', true)->sum('valor'), 2) }}</td>
                                <td class="importe">$ {{ number_format($borrador->where('debe_haber', false)->sum('valor'), 2) }}</td>
                            </tr>
                        @endif
                        <tr>
                            <th colspan="3" scope="row">{{ $borrador->isNotEmpty() ? 'Total contabilizado' : 'Total del asiento' }}</th>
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

    <div wire:ignore.self class="modal fade" id="modalGeneral" tabindex="-1" aria-labelledby="tituloAsiento"
         aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable modal-fullscreen-md-down">
            <form class="modal-content editor-asiento" wire:submit.prevent="store">
                <div class="modal-header">
                    <span class="icono-libro"><i class="fas fa-book" aria-hidden="true"></i></span>
                    <div class="me-auto">
                        <small>CONTABILIDAD</small>
                        <h4 id="tituloAsiento" class="modal-title">{{ $id_seleccionado ? 'Editar asiento #'.$id_seleccionado : 'Nuevo asiento manual' }}</h4>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    @if ($errors->any())
                        <ul class="alert alert-warning ps-4" role="alert">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    @endif
                    <section class="bloque-asiento">
                        <h5><i class="far fa-file-alt me-2" aria-hidden="true"></i>Datos del asiento</h5>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label" for="fechaAsiento">Fecha contable</label>
                                <input id="fechaAsiento" type="datetime-local" class="form-control" wire:model="fecha">
                            </div>
                            <div class="col-md-8">
                                <a href="{{ url('conceptos') }}" class="float-end" target="_blank" rel="noopener">Ver conceptos <i class="fas fa-external-link-alt ms-1"></i></a>
                                <label class="form-label" for="conceptoAsiento">Concepto</label>
                                <select id="conceptoAsiento" class="form-select" wire:model="concepto_id">
                                    <option value="">Selecciona un concepto</option>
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
                                <label class="form-label" for="motivoAsiento">Motivo</label>
                                <textarea id="motivoAsiento" class="form-control" rows="2" placeholder="Describe la operación contable" wire:model="descripcion"></textarea>
                            </div>
                        </div>
                    </section>
                    <section class="bloque-asiento mt-3">
                        <h5><i class="fas fa-list-ul me-2" aria-hidden="true"></i>Cuentas contables
                            <span class="badge rounded-pill bg-secondary ms-1">{{ count($this->asientos) }}</span>
                        </h5>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-search" aria-hidden="true"></i></span>
                            <input type="search" class="form-control" wire:model.debounce.250ms="search"
                                   onkeydown="if(event.key==='Enter') event.preventDefault()"
                                   aria-label="Buscar cuenta por código o nombre" placeholder="Buscar cuenta por código o nombre">
                        </div>
                        @if ($search !== '')
                            <div class="list-group resultados-cuentas">
                                @forelse ($planCuentasBuscador as $plan)
                                    <button type="button" class="list-group-item list-group-item-action d-flex align-items-center gap-2"
                                            wire:key="resultado-{{ $plan->id }}" wire:click="agregarCuenta({{ $plan->id }})">
                                        <strong>{{ $plan->codigo }}</strong> {{ $plan->nombre }}
                                        <i class="fas fa-plus ms-auto text-primary" aria-hidden="true"></i>
                                    </button>
                                @empty
                                    <div class="list-group-item text-muted">No se encontraron cuentas.</div>
                                @endforelse
                            </div>
                        @endif
                        @php
                            $totalDebe = $totalHaber = 0;
                        @endphp
                        @forelse ($this->asientos as $key => $asi)
                            @php
                                $ladoDebe = (bool) $asi['debe_haber'];
                                $totalDebe += (int) round((float) $asi['debe'] * 100);
                                $totalHaber += (int) round((float) $asi['haber'] * 100);
                            @endphp
                            <div class="linea-asiento" wire:key="linea-{{ $id_seleccionado }}-{{ $key }}-{{ $asi['cuenta_id'] }}">
                                <div class="nombre-cuenta">
                                    <strong class="d-block">{{ $asi['cuenta_codigo'] }}</strong>{{ $asi['cuenta_nombre'] }}
                                </div>
                                <div class="centro-asiento">
                                    <label for="centro-{{ $key }}">Centro de costos</label>
                                    <select id="centro-{{ $key }}" class="form-select" wire:change="actualizarCentro({{ $key }}, $event.target.value)">
                                        <option value="0" {{ !$asi['sedes_centro_costos'] ? 'selected' : '' }}>Ninguno</option>
                                        @foreach ($sedes as $se)
                                            <optgroup label="{{ $se->name }}">
                                                @foreach ($centro_costos->where('sede_id', $se->id) as $centro)
                                                    <option value="{{ $centro->id }}" {{ $asi['sedes_centro_costos'] == $centro->id ? 'selected' : '' }}>
                                                        {{ optional($centro->sede)->name ?? 'Sin sede' }} · {{ optional($centro->centroCostos)->name ?? 'Sin centro de costos' }}
                                                    </option>
                                                @endforeach
                                            </optgroup>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <span class="d-block fw-bold">Movimiento</span>
                                    <div class="btn-group w-100" role="group" aria-label="Movimiento de {{ $asi['cuenta_codigo'] }}">
                                        @foreach (['Debe', 'Haber'] as $lado)
                                            @php $activo = ($lado === 'Debe') === $ladoDebe; @endphp
                                            <button type="button" class="btn {{ $activo ? 'btn-primary' : 'btn-default' }}"
                                                    aria-pressed="{{ $activo ? 'true' : 'false' }}"
                                                    @if (!$activo) wire:click="actualizarDebHaber({{ $key }})" title="Cambiar y reiniciar el importe" @endif>{{ $lado }}</button>
                                        @endforeach
                                    </div>
                                </div>
                                <div wire:key="valor-{{ $key }}-{{ $ladoDebe ? 'debe' : 'haber' }}">
                                    <label for="monto-{{ $key }}">Importe</label>
                                    <div class="input-group">
                                        <span class="input-group-text">$</span>
                                        <input id="monto-{{ $key }}" class="form-control text-end" type="number" step="0.01" inputmode="decimal"
                                               value="{{ $ladoDebe ? $asi['debe'] : $asi['haber'] }}"
                                               wire:change="actualizarValores({{ $key }}, $event.target.value)">
                                    </div>
                                </div>
                                <button type="button" class="btn btn-outline-danger quitar-cuenta" title="Quitar cuenta"
                                        aria-label="Quitar cuenta {{ $asi['cuenta_codigo'] }}" wire:click="elminarCuenta({{ $key }})"><i class="fas fa-trash"></i></button>
                            </div>
                        @empty
                            <div class="text-center text-muted pt-4 pb-2">
                                <i class="fas fa-layer-group fa-2x mb-2" aria-hidden="true"></i>
                                <strong class="d-block">Aún no hay cuentas</strong>
                                Busca y selecciona al menos dos cuentas para registrar el asiento.
                            </div>
                        @endforelse
                    </section>
                </div>
                @php $saldoAsiento = abs($totalDebe - $totalHaber); @endphp
                <div class="modal-footer">
                    <div class="balance-asiento me-auto" aria-live="polite">
                        <div>Debe<strong>$ {{ number_format($totalDebe / 100, 2) }}</strong></div>
                        <div>Haber<strong>$ {{ number_format($totalHaber / 100, 2) }}</strong></div>
                        <div class="{{ $saldoAsiento ? 'text-danger' : ($totalDebe > 0 ? 'text-success' : '') }}">
                            {{ !$saldoAsiento && $totalDebe > 0 ? 'Cuadrado' : 'Diferencia' }}
                            <strong>$ {{ number_format($saldoAsiento / 100, 2) }}</strong>
                        </div>
                    </div>
                    <button type="button" class="btn btn-default" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="store">
                        <i class="fas fa-save me-1" aria-hidden="true"></i>{{ $this->editandoBorrador ? 'Guardar borrador sin contabilizar' : 'Guardar asiento' }}
                    </button>
                </div>
            </form>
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

    window.addEventListener('confirmarRegularizacion', async function (event) {
        const { id, texto, firma } = event.detail;
        const respuesta = await Swal.fire({
            title: 'Regularizar asiento #' + id,
            text: texto,
            icon: 'warning',
            showCancelButton: true,
            focusCancel: true,
            confirmButtonText: 'Regularizar asiento',
            cancelButtonText: 'Cancelar'
        });
        if (respuesta.isConfirmed || respuesta.value === true) {
            Livewire.find(document.getElementById('modalGeneral').closest('[wire\\:id]').getAttribute('wire:id'))
                .call('revisarDebito', id, firma);
        }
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
