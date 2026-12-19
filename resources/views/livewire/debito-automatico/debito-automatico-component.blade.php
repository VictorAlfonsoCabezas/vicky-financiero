<div class="debitos panel panel-inverse">
    <div class="panel-heading">
        <h2 class="panel-title">
            <i class="fas fa-calendar-alt me-2" aria-hidden="true"></i>Cuotas pendientes
            <span class="badge rounded-pill bg-primary ms-2">{{ $detalle->total() }}</span>
        </h2>
        <span wire:loading role="status">Actualizando…</span>
    </div>
    <div class="panel-body border-bottom">
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label fw-bold" for="search">Socio</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-search" aria-hidden="true"></i></span>
                    <input type="search" wire:model.debounce.350ms="search" id="search" class="form-control"
                           placeholder="Nombre, apellido o identificación">
                </div>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label fw-bold" for="fechaInicio">Vencimiento desde</label>
                <input type="date" class="form-control" id="fechaInicio" wire:model="fechaInicio">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label fw-bold" for="fechaFin">Vencimiento hasta</label>
                <input type="date" class="form-control" id="fechaFin" wire:model="fechaFin">
            </div>
        </div>
    </div>
    <div class="table-responsive">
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
    @if ($detalle->total())
        <div class="panel-footer d-flex flex-wrap gap-2 align-items-center justify-content-between">
            <span>{{ $detalle->firstItem() }}–{{ $detalle->lastItem() }} de {{ $detalle->total() }} cuotas</span>
            {{ $detalle->links() }}
        </div>
    @endif
</div>
