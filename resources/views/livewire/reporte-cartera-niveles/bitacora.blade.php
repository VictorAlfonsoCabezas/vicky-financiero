<div wire:ignore.self class="modal fade" id="cartera-bitacora-modal" tabindex="-1"
    aria-labelledby="cartera-bitacora-titulo" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="cartera-bitacora-titulo">Bitácora de cobranza</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                @if ($cuotaGestion)
                    <p class="text-muted"><strong>Crédito {{ $cuotaGestion->code_folder_header }} · Cuota {{ $cuotaGestion->numero_cuota }}</strong>
                        · Vence el {{ date('d/m/Y', strtotime($cuotaGestion->date_vencimiento)) }}</p>

                    <section class="border rounded p-3 mb-3" aria-labelledby="cartera-contacto-titulo">
                        <h3 id="cartera-contacto-titulo" class="h6 mb-1">Datos de contacto</h3>
                        @if ($nombreClienteGestion)
                            <p class="fw-bold mb-2">{{ $nombreClienteGestion }}</p>
                        @endif
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <h4 class="h6 small mb-1">Teléfonos del cliente</h4>
                                <ul class="list-unstyled mb-0">
                                    @forelse ($telefonosCliente as $tipo => $telefono)
                                        <li><span class="text-muted">{{ $tipo }}</span> · {{ $telefono }}</li>
                                    @empty
                                        <li class="text-muted">Sin teléfonos registrados.</li>
                                    @endforelse
                                </ul>
                            </div>
                            <div class="col-sm-6">
                                <h4 class="h6 small mb-1">Teléfonos de referencias</h4>
                                <ul class="list-unstyled mb-0">
                                    @forelse ($referenciasCliente as $referencia)
                                        <li><span class="text-muted">{{ $referencia->nombres_apellidos ?: 'Referencia' }}</span> · {{ $referencia->celular }}</li>
                                    @empty
                                        <li class="text-muted">Sin referencias con teléfono registrado.</li>
                                    @endforelse
                                </ul>
                            </div>
                            @if ($tieneGarante)
                                <div class="col-12">
                                    <div class="border-top pt-2">
                                        <h4 class="h6 small mb-1">Garante</h4>
                                        @if ($nombreGarante !== '')
                                            <p class="fw-bold mb-1">{{ $nombreGarante }}</p>
                                        @endif
                                        <ul class="list-unstyled mb-0">
                                            @forelse ($telefonosGarante as $tipo => $telefono)
                                                <li><span class="text-muted">{{ $tipo }}</span> · {{ $telefono }}</li>
                                            @empty
                                                <li class="text-muted">Garante sin teléfonos registrados.</li>
                                            @endforelse
                                        </ul>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </section>

                    <form wire:submit.prevent="guardarGestion" class="border rounded p-3 mb-4">
                        <h3 class="h6 mb-3">Registrar gestión</h3>
                        <div class="row g-3">
                            <div class="col-sm-4">
                                <label for="gestion-fecha" class="form-label">Fecha de gestión</label>
                                <input id="gestion-fecha" type="date" required max="{{ today()->toDateString() }}"
                                    class="form-control @error('gestionFecha') is-invalid @enderror" wire:model.defer="gestionFecha">
                                @error('gestionFecha') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-sm-4">
                                <label for="gestion-canal" class="form-label">Canal</label>
                                <select id="gestion-canal" required class="form-select @error('gestionCanal') is-invalid @enderror" wire:model.defer="gestionCanal">
                                    <option value="">Selecciona un canal</option>
                                    @foreach ($canalesGestion as $valor => $etiqueta)
                                        <option value="{{ $valor }}">{{ $etiqueta }}</option>
                                    @endforeach
                                </select>
                                @error('gestionCanal') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-sm-4">
                                <label for="gestion-resultado" class="form-label">Resultado</label>
                                <select id="gestion-resultado" required class="form-select @error('gestionResultado') is-invalid @enderror" wire:model.lazy="gestionResultado">
                                    <option value="">Selecciona un resultado</option>
                                    @foreach ($resultadosGestion as $valor => $etiqueta)
                                        <option value="{{ $valor }}">{{ $etiqueta }}</option>
                                    @endforeach
                                </select>
                                @error('gestionResultado') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-sm-6">
                                <label for="gestion-compromiso" class="form-label">Fecha de compromiso @if ($gestionResultado !== 'promesa_pago') <span class="text-muted">(opcional)</span> @endif</label>
                                <input id="gestion-compromiso" type="date" @if ($gestionResultado === 'promesa_pago') required @endif
                                    class="form-control @error('gestionCompromiso') is-invalid @enderror" wire:model.defer="gestionCompromiso">
                                @error('gestionCompromiso') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-sm-6">
                                <label for="gestion-seguimiento" class="form-label">Próximo seguimiento <span class="text-muted">(opcional)</span></label>
                                <input id="gestion-seguimiento" type="date"
                                    class="form-control @error('gestionSeguimiento') is-invalid @enderror" wire:model.defer="gestionSeguimiento">
                                @error('gestionSeguimiento') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-12">
                                <label for="gestion-nota" class="form-label">Nota</label>
                                <textarea id="gestion-nota" rows="3" maxlength="2000" required
                                    class="form-control @error('gestionNota') is-invalid @enderror" wire:model.defer="gestionNota"></textarea>
                                @error('gestionNota') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>
                        <div class="d-flex align-items-center flex-wrap gap-2 mt-3">
                            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="guardarGestion">
                                <span wire:loading.remove wire:target="guardarGestion">Guardar gestión</span>
                                <span wire:loading wire:target="guardarGestion">Guardando…</span>
                            </button>
                            @if ($gestionGuardada)
                                <span class="text-success" role="status">Gestión registrada.</span>
                            @endif
                        </div>
                    </form>

                    <h3 class="h6">Historial de gestiones</h3>
                    <ul class="list-group list-group-flush">
                        @forelse ($historial as $gestion)
                            <li class="list-group-item px-0" wire:key="cartera-gestion-{{ $gestion->id }}">
                                <div class="d-flex flex-wrap gap-2 justify-content-between">
                                    <strong>{{ $canalesGestion[$gestion->canal] }} · {{ $resultadosGestion[$gestion->resultado] }}</strong>
                                    <span class="text-muted">{{ $gestion->fecha_gestion->format('d/m/Y') }} · {{ $gestion->usuario }}</span>
                                </div>
                                <p class="mb-1 text-break">{!! nl2br(e($gestion->nota)) !!}</p>
                                @if ($gestion->fecha_compromiso)
                                    <div class="small">Compromiso de pago {{ $gestion->fecha_compromiso->format('d/m/Y') }}</div>
                                @endif
                                @if ($gestion->fecha_seguimiento)
                                    <div class="small">Próximo seguimiento {{ $gestion->fecha_seguimiento->format('d/m/Y') }}</div>
                                @endif
                            </li>
                        @empty
                            <li class="list-group-item px-0 text-muted">Todavía no hay gestiones para esta cuota.</li>
                        @endforelse
                    </ul>
                    @if ($hayMasGestiones)
                        <button type="button" class="btn btn-sm btn-outline-secondary mt-3"
                            wire:click="verMasGestiones" wire:loading.attr="disabled" wire:target="verMasGestiones">Ver más gestiones</button>
                    @endif
                @else
                    <p class="text-muted mb-0">La cuota ya no está disponible en el reporte.</p>
                @endif
            </div>
        </div>
    </div>
</div>
