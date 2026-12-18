<div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">
        <div class="modal-header">
            <h4 class="modal-title" id="approval-details-title">
                <i class="fa fa-file-invoice-dollar text-primary me-2" aria-hidden="true"></i> Detalles de la solicitud
            </h4>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <div class="modal-body">
            <div wire:loading wire:target="abrirModal" class="alert alert-info" role="status">Cargando detalles…</div>
            <div wire:loading.remove wire:target="abrirModal">
                @if ($detalleSolicitud)
                    @php
                        $info = $detalleSolicitud;
                        $pendiente = $info['estado'] === 'PENDIENTE';
                        $colorEstado = $pendiente ? 'bg-warning text-dark' : ($info['estado'] === 'APROBADO' ? 'bg-success' : 'bg-danger');
                    @endphp
                    <div wire:key="revision-movimiento-{{ $id_seleccionado }}">
                        <div class="row g-4 mb-4">
                            <section class="col-lg-6">
                                <h5 class="approval-section"><i class="fa fa-user me-2" aria-hidden="true"></i>Cliente y cuenta</h5>
                                <dl class="row g-2 mb-0">
                                    <dt class="col-sm-4">Cliente</dt>
                                    <dd class="col-sm-8">{{ $info['cliente'] ?: 'No disponible' }}</dd>
                                    <dt class="col-sm-4">Identificación</dt>
                                    <dd class="col-sm-8">{{ $info['documento'] ?: 'No disponible' }}</dd>
                                    <dt class="col-sm-4">Tipo de ahorro</dt>
                                    <dd class="col-sm-8">{{ $info['tipo'] ?: 'No disponible' }}</dd>
                                    <dt class="col-sm-4">Cuenta</dt>
                                    <dd class="col-sm-8 fw-bold">{{ $info['cuenta'] ?: 'No disponible' }}</dd>
                                </dl>
                            </section>
                            <section class="col-lg-6">
                                <h5 class="approval-section"><i class="fa fa-calendar-check me-2" aria-hidden="true"></i>Registro y revisión</h5>
                                <dl class="row g-2 mb-0">
                                    <dt class="col-sm-4">Registrado por</dt>
                                    <dd class="col-sm-8">{{ $user_nombres ?: 'No disponible' }}</dd>
                                    <dt class="col-sm-4">Fecha de solicitud</dt>
                                    <dd class="col-sm-8">{{ $fecha_creacion ?: 'No disponible' }}</dd>
                                    <dt class="col-sm-4">Revisado por</dt>
                                    <dd class="col-sm-8">{{ $pendiente ? 'Sin revisar' : ($info['revisor'] ?: 'No registrado') }}</dd>
                                    <dt class="col-sm-4">Fecha de revisión</dt>
                                    <dd class="col-sm-8">{{ $pendiente ? 'Sin revisar' : ($info['fecha_revision'] ?: 'No registrada') }}</dd>
                                </dl>
                            </section>
                        </div>

                        <div class="approval-amount border d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
                            <div>
                                <div class="fw-semibold">Solicitud #{{ $id_seleccionado }}</div>
                                <span class="badge {{ $colorEstado }}">{{ $info['estado'] }}</span>
                            </div>
                            <div class="text-end">
                                <div>Valor solicitado</div>
                                <strong class="fs-3">$ {{ number_format((float) $valor, 2, '.', ',') }}</strong>
                            </div>
                        </div>
                        @if ($info['motivo'])
                            <div class="alert alert-danger text-break"><strong>Motivo del rechazo</strong><br>{{ $info['motivo'] }}</div>
                        @endif

                        <section class="mb-4">
                            <h5 class="approval-section"><i class="fa fa-university me-2" aria-hidden="true"></i>Datos del depósito</h5>
                            <div class="table-responsive">
                                <table class="table table-bordered align-middle approval-detail-table">
                                    <thead>
                                        <tr>
                                            <th>Forma de pago</th>
                                            <th>Banco</th>
                                            <th>Cuenta bancaria</th>
                                            <th>Comprobante</th>
                                            <th>N.º de depósito</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td>{{ $info['forma'] ?: 'No registrada' }}</td>
                                            <td>{{ $banco ?: 'Sin banco registrado' }}</td>
                                            <td>{{ $numero_cuenta ?: '—' }}</td>
                                            <td>{{ $comprobante ?: 'No registrado' }}</td>
                                            <td>{{ $numero_deposito ?: 'No registrado' }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <strong>Observación</strong>
                            <p class="text-break mb-0" style="white-space: pre-line">{{ $observacionTransferencia ?: 'Sin observación' }}</p>
                        </section>

                        @if ($info['reglas'])
                            <section class="mb-4">
                                <h5 class="approval-section"><i class="fa fa-list me-2" aria-hidden="true"></i>Reglas de la aprobación</h5>
                                <div class="table-responsive">
                                    <table class="table table-bordered align-middle approval-detail-table mb-0">
                                        <thead>
                                            <tr><th>Concepto</th><th class="text-end">Original</th><th class="text-end">Cobrado</th><th>Asiento</th></tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($info['reglas'] as $regla)
                                                <tr>
                                                    <td>{{ $regla['concepto'] }}</td>
                                                    <td class="text-end">$ {{ number_format($regla['valor_original'] ?? $regla['valor'], 2) }}</td>
                                                    <td class="text-end">{{ $regla['cobrar'] ? '$ ' . number_format($regla['valor'], 2) : 'Sin cobro' }}</td>
                                                    <td>{{ isset($regla['asiento_id']) ? '#' . $regla['asiento_id'] : '—' }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </section>
                        @endif

                        <section>
                            <h5 class="approval-section"><i class="fa fa-paperclip me-2" aria-hidden="true"></i>Comprobante adjunto</h5>
                            @if ($path)
                                <a href="{{ asset($path) }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm">
                                    <i class="fa fa-external-link-alt me-1" aria-hidden="true"></i> Abrir comprobante
                                </a>
                                @if (in_array(strtolower(pathinfo(parse_url($path, PHP_URL_PATH), PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp']))
                                    <img class="approval-receipt img-fluid d-block mx-auto mt-3" src="{{ asset($path) }}" alt="Comprobante de la solicitud #{{ $id_seleccionado }}">
                                @endif
                            @else
                                <p class="text-muted mb-0">Esta solicitud no tiene un comprobante adjunto.</p>
                            @endif
                        </section>
                    </div>
                @endif
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-white" data-bs-dismiss="modal">Cerrar</button>
        </div>
    </div>
</div>
