<div class="debitos panel panel-inverse">
    <div class="panel-heading">
        <h2 class="panel-title">
            <i class="fas fa-calendar-alt me-2" aria-hidden="true"></i>{{ $historial ? 'Historial de débitos' : 'Cuotas pendientes' }}
            <span class="badge rounded-pill bg-primary ms-2">{{ $detalle->total() }}</span>
        </h2>
        <span wire:loading role="status">Actualizando…</span>
    </div>
    <div class="panel-body border-bottom">
        <div class="nav nav-pills mb-3" aria-label="Vista de cuotas">
            <button type="button" class="nav-link {{ !$historial ? 'active' : '' }}" wire:click="$set('historial', false)"
                    aria-pressed="{{ !$historial ? 'true' : 'false' }}">Pendientes</button>
            <button type="button" class="nav-link {{ $historial ? 'active' : '' }}" wire:click="$set('historial', true)"
                    aria-pressed="{{ $historial ? 'true' : 'false' }}"><i class="fas fa-history me-1"></i>Historial de pagos</button>
        </div>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label fw-bold" for="search">Socio</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-search" aria-hidden="true"></i></span>
                    <input type="search" wire:model.debounce.350ms="search" id="search" class="form-control"
                           placeholder="Nombre, apellido o identificación">
                </div>
            </div>
            @if ($historial)
                <div class="col-6 col-md-3" wire:key="desde-pago">
                    <label class="form-label fw-bold" for="pagoDesde">Pago desde</label>
                    <input type="date" class="form-control" id="pagoDesde" wire:model="pagoDesde">
                </div>
                <div class="col-6 col-md-3" wire:key="hasta-pago">
                    <label class="form-label fw-bold" for="pagoHasta">Pago hasta</label>
                    <input type="date" class="form-control" id="pagoHasta" wire:model="pagoHasta">
                </div>
                <div class="col-md-6">
                    <label for="origenPago" class="form-label fw-bold">Mostrar pagos</label>
                    <select id="origenPago" class="form-select" wire:model="origenPago">
                        <option value="vinculados">Todos con débito vinculado</option>
                        <option value="mios">Solo los que registré yo</option>
                        <option value="sin_vinculo">Sin débito verificable</option>
                    </select>
                </div>
                <div class="col-md-6 text-md-end align-self-end">
                    <span class="text-muted">Total pagado en el período</span>
                    <strong class="d-block fs-4 text-success">${{ number_format($totalPagado, 2) }}</strong>
                </div>
                @if ($origenPago === 'sin_vinculo')
                    <div class="col-12 text-muted">Estas letras figuran como pagadas por débito automático, pero no tienen un único retiro activo vinculado. Pueden incluir pagos programados.</div>
                @endif
            @else
            <div class="col-6 col-md-3">
                <label class="form-label fw-bold" for="fechaInicio">Vencimiento desde</label>
                <input type="date" class="form-control" id="fechaInicio" wire:model="fechaInicio">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label fw-bold" for="fechaFin">Vencimiento hasta</label>
                <input type="date" class="form-control" id="fechaFin" wire:model="fechaFin">
            </div>
            @endif
        </div>
    </div>
    @if ($historial)
    <div class="table-responsive" wire:key="tabla-historial">
        <table class="table table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th scope="col">Socio</th>
                    <th scope="col">Crédito y letra</th>
                    <th scope="col">Fecha de pago</th>
                    <th scope="col">Cuenta y movimiento</th>
                    <th scope="col" class="text-end">Mora</th>
                    <th scope="col" class="text-end">Faltante trasladado</th>
                    <th scope="col" class="text-end">Pagado</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($detalle as $pago)
                    <tr wire:key="pago-{{ $pago->id }}">
                        <td><strong>{{ $pago->nombres }} {{ $pago->apellidos }}</strong>
                            <small class="text-muted">{{ $pago->numero_documento }}</small></td>
                        <td data-label="Crédito y letra"><strong>#{{ $pago->credito }} · Letra #{{ $pago->numero_cuota }}</strong>
                            <small class="text-muted">Vencimiento {{ $pago->date_vencimiento }}</small></td>
                        <td data-label="Pago">{{ $pago->date_pay }} <small class="text-muted">{{ $pago->hour_pay }}</small></td>
                        <td data-label="Cuenta y movimiento">{{ $pago->cuenta ?: '—' }}
                            <small class="text-muted">{{ $pago->movimiento ? 'DEA '.$pago->movimiento : ($pago->cantidad > 1 ? 'Varios retiros' : 'Sin vínculo') }}</small></td>
                        <td data-label="Mora" class="importe">${{ number_format($pago->interes_mora, 2) }}</td>
                        <td data-label="Faltante trasladado" class="importe">${{ number_format($pago->faltante_prox_cuota, 2) }}</td>
                        <td data-label="Pagado" class="importe"><strong>${{ number_format($pago->valor_pagado, 2) }}</strong>
                            <small class="{{ $pago->faltante_prox_cuota > 0 ? 'text-warning' : 'text-success' }}">
                                {{ $pago->faltante_prox_cuota > 0 ? 'Abono parcial' : 'Pago completo' }}
                            </small></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center py-5">No hay pagos para estos filtros.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @else
    <div class="table-responsive" wire:key="tabla-pendientes">
        <table class="table table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th scope="col">Socio</th>
                    <th scope="col">Crédito</th>
                    <th scope="col">Vencimiento</th>
                    <th scope="col" class="text-end">A pagar sin mora</th>
                    <th scope="col">Cuenta de débito</th>
                    <th scope="col" class="text-end text-nowrap">Saldo disponible</th>
                    <th scope="col" class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($detalle as $det)
                    <tr wire:key="debito-{{ $det->id }}">
                        <td>
                            <strong>{{ $det->nombre_completo }}</strong>
                            <small class="text-muted">Identificación {{ $det->numero_documento }}</small>
                        </td>
                        <td data-label="Crédito">
                            <strong>#{{ $det->credit_folder_headers_id }}</strong>
                            <small class="text-muted">Cuota #{{ $det->numero_cuota }} · ID {{ $det->id }}</small>
                        </td>
                        <td data-label="Vencimiento">
                            {{ $det->date_vencimiento }}
                            @if ($det->dias_mora > 0)
                                <small class="text-danger fw-bold">{{ $det->dias_mora }} {{ $det->dias_mora == 1 ? 'día' : 'días' }} de mora</small>
                            @elseif ($det->dias_mora == 0)
                                <small class="fw-bold">Vence hoy</small>
                            @else
                                <small class="text-muted">Por vencer</small>
                            @endif
                        </td>
                        <td class="importe" data-label="A pagar sin mora">
                            <strong>${{ number_format($det->valor_cuota + $det->faltante_anterior_cuota - $det->saldo_anterior_cuota, 2) }}</strong>
                        </td>
                        <td data-label="Cuenta de débito">
                            @if ($det->opcionesDebito->count() > 1)
                                <select class="form-select form-select-sm" style="min-width: 12rem; max-width: 23rem"
                                        wire:model="cuentasElegidas.{{ $det->id }}"
                                        aria-label="Cuenta para el crédito {{ $det->code_folder_header }}, letra {{ $det->numero_cuota }}">
                                    <option value="">Selecciona una cuenta</option>
                                    @foreach ($det->opcionesDebito as $opcion)
                                        <option value="{{ $opcion->id }}">{{ $opcion->codigo }} · {{ $opcion->tipo_ahorro_name }} · ${{ number_format($opcion->saldo_disponible, 2) }}</option>
                                    @endforeach
                                </select>
                            @elseif ($det->cuentaDebito)
                                {{ $det->cuentaDebito->codigo }} · {{ $det->cuentaDebito->tipo_ahorro_name }}
                            @else
                                <small class="text-muted">Sin cuenta habilitada</small>
                            @endif
                        </td>
                        <td class="importe text-end text-nowrap" data-label="Saldo disponible">
                            @if ($det->cuentaDebito)
                                <strong>${{ number_format($det->cuentaDebito->saldo_disponible, 2) }}</strong>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td>
                            <div class="pagos" wire:key="pagos-{{ $det->id }}-{{ optional($det->cuentaDebito)->id ?? 0 }}">
                                @if ($det->opcionesDebito->isNotEmpty() && $det->numero_cuota > $det->primera_pendiente)
                                    <div class="text-start text-wrap">
                                        @if ($det->vencimiento_primera < $fechaInicio || $det->vencimiento_primera > $fechaFin)
                                            <button type="button" class="btn btn-outline-primary btn-sm"
                                                    wire:click="incluirPrimeraCuota({{ $det->id }})" wire:loading.attr="disabled">
                                                Incluir cuota #{{ $det->primera_pendiente }} en el período
                                            </button>
                                        @else
                                            <strong>Primero paga la cuota #{{ $det->primera_pendiente }}</strong>
                                        @endif
                                        <small class="text-muted">Vencimiento {{ $det->vencimiento_primera }}</small>
                                    </div>
                                @elseif ($det->cuentaDebito)
                                    <button type="button" class="btn btn-primary btn-sm" wire:loading.attr="disabled"
                                            wire:click="debitoAutomaticonotificacion({{ $det->id }}, {{ $det->cuentaDebito->id }}, true)">
                                        Pagar con interés
                                    </button>
                                    <button type="button" class="btn btn-outline-danger btn-sm" wire:loading.attr="disabled"
                                            wire:click="debitoAutomaticonotificacion({{ $det->id }}, {{ $det->cuentaDebito->id }}, false)">
                                        Pagar sin interés
                                    </button>
                                @endif
                                <button type="button" class="btn btn-outline-success btn-sm" wire:loading.attr="disabled"
                                        wire:click="envioWhatsapp({{ $det->id }})" title="Enviar por WhatsApp"
                                        aria-label="Enviar por WhatsApp a {{ $det->nombre_completo }}">
                                    <i class="fab fa-whatsapp fa-lg" aria-hidden="true"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center py-5">
                            <strong>No hay cuotas pendientes para estos filtros.</strong>
                            <small class="text-muted">Revisa el socio o el período de vencimiento.</small>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @endif
    @if ($detalle->total())
        <div class="panel-footer d-flex flex-wrap gap-2 align-items-center justify-content-between">
            <span>{{ $detalle->firstItem() }}–{{ $detalle->lastItem() }} de {{ $detalle->total() }} cuotas</span>
            {{ $detalle->links() }}
        </div>
    @endif
</div>
