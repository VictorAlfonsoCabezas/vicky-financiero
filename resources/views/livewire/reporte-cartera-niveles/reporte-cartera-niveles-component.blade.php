<div>
    <h1 class="page-header mb-1">Reporte de niveles de cartera</h1>
    <p class="text-muted mb-4">Consulta las cuotas actualmente pendientes por vencimiento y calcula la mora al corte elegido.</p>

    <section class="panel panel-inverse mb-4" aria-labelledby="cartera-filtros">
        <div class="panel-heading">
            <h2 id="cartera-filtros" class="panel-title"><i class="fa fa-filter me-2" aria-hidden="true"></i>Período del reporte</h2>
        </div>
        <div class="panel-body">
            <div class="row g-3">
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="form-label" for="cartera-desde">Vencimiento desde</label>
                    <input id="cartera-desde" type="date" required max="{{ today()->toDateString() }}"
                        class="form-control @error('fecha_inicio') is-invalid @enderror" wire:model.lazy="fecha_inicio">
                    @error('fecha_inicio') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="form-label" for="cartera-hasta">Hasta · Fecha de corte</label>
                    <input id="cartera-hasta" type="date" required max="{{ today()->toDateString() }}"
                        class="form-control @error('fecha_fin') is-invalid @enderror" wire:model.lazy="fecha_fin">
                    @error('fecha_fin') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>
        </div>
    </section>

    <section class="panel panel-inverse" aria-labelledby="cartera-resultado">
        <div class="panel-heading">
            <h2 id="cartera-resultado" class="panel-title">
                <i class="fa fa-list me-2" aria-hidden="true"></i>Cuotas pendientes
                <span class="badge bg-primary ms-2">{{ $cuotas->total() }}</span>
            </h2>
        </div>
        <div class="panel-body p-0">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2 border-bottom">
                <div class="text-muted">
                    <span class="fw-bold">Período consultado</span>
                    <time datetime="{{ $desdeAplicado }}">{{ date('d/m/Y', strtotime($desdeAplicado)) }}</time>
                    al <time datetime="{{ $hastaAplicado }}">{{ date('d/m/Y', strtotime($hastaAplicado)) }}</time>
                    <div class="small">Días de gracia configurados: {{ $diasGracia ?: 'No aplica' }}</div>
                </div>
                <button type="button" class="btn btn-sm btn-outline-success" wire:click="export"
                    wire:loading.attr="disabled" @if (!$cuotas->total()) disabled @endif>
                    <i class="far fa-file-excel me-1" aria-hidden="true"></i>
                    <span wire:loading.remove wire:target="export">Exportar Excel</span>
                    <span wire:loading wire:target="export">Generando Excel…</span>
                </button>
            </div>
            <div wire:loading wire:target="fecha_inicio,fecha_fin,page" class="px-3 py-2 text-muted" role="status">
                <i class="fa fa-spinner fa-spin me-1" aria-hidden="true"></i> Actualizando…
            </div>
            <div class="table-responsive" tabindex="0" aria-labelledby="cartera-resultado" role="region">
                <table class="table table-striped table-hover align-middle mb-0">
                    <thead class="table-light text-nowrap">
                        <tr>
                            <th scope="col">Socio</th>
                            <th scope="col">Contacto</th>
                            <th scope="col">Crédito / cuota</th>
                            <th scope="col">Vencimiento</th>
                            <th scope="col">Gracia aplicada</th>
                            <th scope="col">Nivel de mora</th>
                            <th scope="col" class="text-end">Valor cuota</th>
                            <th scope="col" class="text-end">Interés de mora</th>
                            <th scope="col" class="text-end">Total</th>
                            <th scope="col">Cobranza</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($cuotas as $cuota)
                            <tr wire:key="cartera-cuota-{{ $cuota->id }}">
                                <td>
                                    <div class="fw-bold">{{ $cuota->nombreCliente ?? 'Socio sin registrar' }}</div>
                                    <div class="small text-muted text-nowrap">N.º {{ $cuota->customer_id ?? '—' }} · {{ $cuota->cedulaCliente ?? '—' }}</div>
                                </td>
                                <td class="small">
                                    <div>{{ $cuota->celularCliente ?? '—' }}</div>
                                    <div>{{ $cuota->correoCliente }}</div>
                                    <div class="text-muted">{{ $cuota->direccionCliente }}</div>
                                </td>
                                <td class="text-nowrap">{{ $cuota->code_folder_header }} <span class="text-muted">/ {{ $cuota->numero_cuota }}</span></td>
                                <td class="text-nowrap">{{ date('d/m/Y', strtotime($cuota->date_vencimiento)) }}</td>
                                <td class="text-nowrap">
                                    @if ($cuota->diasGraciaAplicados)
                                        {{ $cuota->diasGraciaAplicados }} {{ $cuota->diasGraciaAplicados === 1 ? 'día' : 'días' }}
                                    @else
                                        <span class="text-muted">No aplica</span>
                                    @endif
                                </td>
                                <td class="text-nowrap">
                                    <span class="badge {{ ['bg-secondary', 'bg-primary', 'bg-warning text-dark', 'bg-danger', 'bg-dark'][$cuota->nivelMora] }}">{{ $niveles[$cuota->nivelMora] }}</span>
                                    <div class="small text-muted">{{ $cuota->diasInteres }} {{ $cuota->diasInteres === 1 ? 'día' : 'días' }} de mora</div>
                                </td>
                                <td class="text-end text-nowrap">{{ number_format($cuota->valor_cuota, 2) }}</td>
                                <td class="text-end text-nowrap">{{ number_format($cuota->valorInteres, 2) }}</td>
                                <td class="text-end text-nowrap fw-bold">{{ number_format($cuota->totalCartera, 2) }}</td>
                                <td class="text-nowrap">
                                    @if ($gestion = $cuota->ultimaGestionCobranza)
                                        <div class="fw-bold small">{{ $canalesGestion[$gestion->canal] }} · {{ $resultadosGestion[$gestion->resultado] }}</div>
                                        <div class="text-muted small">
                                            {{ $gestion->fecha_gestion->format('d/m/Y') }}
                                            @if ($gestion->fecha_compromiso)
                                                · Compromiso {{ $gestion->fecha_compromiso->format('d/m/Y') }}
                                            @elseif ($gestion->fecha_seguimiento)
                                                · Seguimiento {{ $gestion->fecha_seguimiento->format('d/m/Y') }}
                                            @endif
                                        </div>
                                    @else
                                        <div class="small text-muted">Sin gestiones</div>
                                    @endif
                                    <button type="button" class="btn btn-sm btn-outline-primary mt-1"
                                        wire:click="abrirBitacora({{ $cuota->id }})" wire:loading.attr="disabled"
                                        wire:target="abrirBitacora" aria-haspopup="dialog"
                                        aria-label="Gestiones del crédito {{ $cuota->code_folder_header }}, cuota {{ $cuota->numero_cuota }}">
                                        <i class="fa fa-clipboard-list me-1" aria-hidden="true"></i> Gestiones
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center text-muted py-5">No hay cuotas pendientes con vencimiento en el período consultado.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($cuotas->total())
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2 border-top">
                    <small class="text-muted">Mostrando {{ $cuotas->firstItem() }}–{{ $cuotas->lastItem() }} de {{ $cuotas->total() }} cuotas</small>
                    @if ($cuotas->hasPages())
                        <div>{{ $cuotas->links() }}</div>
                    @endif
                </div>
            @endif
        </div>
    </section>
    @include('livewire.reporte-cartera-niveles.bitacora')
</div>
