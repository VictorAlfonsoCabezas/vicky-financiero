<div class="mb-3">
    @if ($archivo)
        <div class="alert {{ $archivo->reversado_en ? 'alert-warning' : 'alert-success' }}">
            <i class="fa fa-history me-1"></i> <strong>Cierre {{ strtolower($archivo->tipo) }} #{{ $archivo->id }} · V{{ $archivo->version }} · {{ $archivo->reversado_en ? 'Reversado' : 'Vigente' }}</strong>
            · {{ $archivo->responsable }} · {{ $archivo->cerrado_en }}
            <div>Estás viendo las cuentas guardadas. La descarga incluye el PDF original completo.</div>
            @if ($archivo->reversado_en)
                <button type="button" class="btn btn-sm btn-outline-dark mt-2" wire:click="consultarSaldosActuales">Consultar saldos actuales</button>
            @endif
        </div>
    @elseif ($bloqueado)
        <div class="alert alert-info">Fechas bloqueadas. Esta consulta parcial se calcula con el plan actual.
            Consulta el período completo en el historial para ver el original.</div>
    @endif
    @if (auth()->user()->admin || auth()->user()->permiso_cierre_contable)
        <div wire:ignore.self wire:key="modal-cierre" id="modal-cierre" class="modal" tabindex="-1"
             aria-labelledby="titulo-cierre" aria-hidden="true" data-bs-backdrop="static">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width: 560px">
                <div class="modal-content border-0 shadow-lg">
                    <div class="modal-header text-white px-4 py-3" style="background:#253342">
                        <div>
                            <small class="fw-bold text-uppercase" style="color:#9de0d8;letter-spacing:1px">
                                Contabilidad · Paso {{ $revision ? 2 : 1 }} de 2
                            </small>
                            <h4 id="titulo-cierre" class="modal-title mt-1">{{ $revision ? 'Revisar cierre contable' : 'Cerrar período contable' }}</h4>
                        </div>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar" wire:loading.attr="disabled"></button>
                    </div>
                    <div class="modal-body p-4">
                        @if (!$revision)
                            <div wire:key="fechas-cierre">
                                <p>Selecciona las fechas para cerrar el <strong>Balance general</strong> y el <strong>Estado de resultados</strong>. Se incluyen ambos días.</p>
                                <div class="row g-3">
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label fw-bold" for="cierre-desde">Desde</label>
                                        <input type="date" id="cierre-desde" class="form-control" wire:model.defer="cierreDesde" max="{{ today()->toDateString() }}" required>
                                    </div>
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label fw-bold" for="cierre-hasta">Hasta</label>
                                        <input type="date" id="cierre-hasta" class="form-control" wire:model.defer="cierreHasta" max="{{ today()->toDateString() }}" required>
                                    </div>
                                </div>
                                <div class="d-flex gap-2 mt-3">
                                    <button class="btn btn-sm btn-outline-secondary" type="button" wire:click="periodoAnterior('mensual')" wire:loading.attr="disabled">Mes anterior</button>
                                    <button class="btn btn-sm btn-outline-secondary" type="button" wire:click="periodoAnterior('anual')" wire:loading.attr="disabled">Año anterior</button>
                                </div>
                                <div class="bg-light rounded p-3 mt-4 text-muted">
                                    <i class="fa fa-info-circle text-primary me-1"></i> Podrás revisar los saldos antes de confirmar. El cierre incluye todas las cuentas.
                                </div>
                            </div>
                        @else
                            <div wire:key="resumen-cierre">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <strong>{{ date('d/m/Y', strtotime($revision['inicio'])) }} al {{ date('d/m/Y', strtotime($revision['fin'])) }}</strong>
                                    <span class="badge {{ $revision['advertencia'] ? 'bg-warning text-dark' : 'bg-success' }}">{{ $revision['asientos'] }} asientos</span>
                                </div>
                                @if ($revision['advertencia'])
                                    <div class="alert alert-warning">{{ $revision['advertencia'] }}</div>
                                @endif
                                <table class="table table-sm">
                                    @foreach (['debe','haber','ingresos','gastos','resultado'] as $campo)
                                        <tr class="{{ $campo === 'resultado' ? 'table-light fw-bold' : '' }}"><th>{{ ucfirst($campo) }}</th><td class="text-end">$ {{ number_format($revision[$campo], 2) }}</td></tr>
                                    @endforeach
                                </table>
                                <label for="nota-cierre" class="form-label">Observaciones (opcional)</label>
                                <textarea id="nota-cierre" class="form-control" maxlength="1000" wire:model.defer="observacionesCierre"></textarea>
                                <div class="alert alert-warning mt-3 mb-0">Se guardará la versión V{{ $revision['version'] }} de ambos reportes y sus PDF. Para modificar los asientos se necesitará una reapertura autorizada.</div>
                            </div>
                        @endif
                        @if ($errors->any())
                            <div class="alert alert-danger mt-3 mb-0" role="alert">{{ $errors->first() }}</div>
                        @endif
                    </div>
                    <div class="modal-footer px-4 bg-light">
                        @if ($revision)
                            <button type="button" class="btn btn-outline-secondary" wire:click="editarFechasCierre" wire:loading.attr="disabled">Cambiar fechas</button>
                            <button type="button" class="btn btn-danger" wire:click="confirmarCierre" wire:loading.attr="disabled">
                                <span wire:loading.remove wire:target="confirmarCierre">Confirmar cierre</span>
                                <span wire:loading wire:target="confirmarCierre">Guardando…</span>
                            </button>
                        @else
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button type="button" class="btn btn-primary" wire:click="revisarCierre" wire:loading.attr="disabled">Revisar período <i class="fa fa-arrow-right ms-1"></i></button>
                        @endif
                    </div>
                </div>
            </div>
        </div>
        @push('scripts')
        <script>
            document.addEventListener('livewire:load', function () {
                const modal = document.getElementById('modal-cierre');
                window.addEventListener('advertencia-cierre', async function (event) {
                    const { mensaje, aviso } = event.detail;
                    const respuesta = await Swal.fire({
                        target: modal,
                        icon: 'warning',
                        title: '¿Deseas continuar?',
                        text: mensaje + ' Después del cierre, corregir estos asientos requerirá una reapertura autorizada.',
                        showCancelButton: true,
                        focusCancel: true,
                        confirmButtonText: 'Sí, continuar',
                        cancelButtonText: 'No, volver',
                        stopKeydownPropagation: true
                    });
                    if (respuesta.isConfirmed || respuesta.value === true) {
                        Livewire.find(modal.closest('[wire\\:id]').getAttribute('wire:id')).call('revisarCierre', aviso);
                    }
                });
                window.addEventListener('abrir-cierre-contable', function () {
                    bootstrap.Modal.getOrCreateInstance(modal).show();
                });
                window.addEventListener('ocultar-cierre-contable', function () {
                    bootstrap.Modal.getOrCreateInstance(modal).hide();
                });
                modal.addEventListener('hidden.bs.modal', function () {
                    document.getElementById('abrir-cierre')?.focus();
                });
            });
        </script>
        @endpush
    @endif
</div>
