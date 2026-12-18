@extends('layouts.app')
@section('title', 'Aprobación de movimientos')
@section('custom_css_rules')
<style>
    .approval-module .panel { border-radius: 6px; overflow: hidden; }
    .approval-module .panel-heading { padding: 14px 18px; }
    .approval-module .form-label { font-weight: 600; }
    .approval-table { font-size: 13px; }
    .approval-table th { padding: 14px; background: #f0f3f5; color: #495057; white-space: nowrap; }
    .approval-table td { padding: 12px 14px; }
    .approval-observation { min-width: 180px; max-width: 300px; overflow-wrap: anywhere; }
    .approval-actions { min-width: 190px; }
    .approval-table td:first-child { font-variant-numeric: tabular-nums; }
    .approval-module .pagination { margin-bottom: 0; }
    .approval-module .modal-content { border-radius: 6px; overflow: hidden; }
    .approval-module .modal-header, .approval-module .modal-body { padding: 20px 24px; }
    .approval-module .modal-title { font-size: 16px; font-weight: 600; }
    .approval-module .modal-footer { padding: 16px 24px; background: #f8f9fa; flex-shrink: 0; }
    .approval-module .modal-content > form { display: flex; flex-direction: column; flex: 1 1 auto; min-height: 0; overflow: hidden; }
    .approval-module .modal-content > form > .modal-body { overflow-y: auto; min-height: 0; }
    .approval-module dd { margin-bottom: 0; overflow-wrap: anywhere; }
    .approval-amount { padding: 16px; border-radius: 6px; background: #cce3f8; color: #15395a; font-variant-numeric: tabular-nums; }
    .approval-section { font-size: 14px; font-weight: 600; padding-bottom: 12px; margin-bottom: 16px; border-bottom: 1px solid #dee2e6; }
    .approval-section > i { color: #348fe2; }
    .approval-detail-table { min-width: 580px; }
    .approval-detail-table th { background: #f0f3f5; white-space: nowrap; }
    .approval-detail-table td { overflow-wrap: anywhere; min-width: 105px; }
    .approval-receipt { max-height: 55vh; object-fit: contain; }
    @media (max-width: 767px) { .approval-module .page-header { font-size: 24px; } }
</style>
@stop
@section('content')
    <livewire:customer-movimiento-aprobacion.customer-movimiento-aprobacion-component />
@endsection
@section('scripts')
    <script>
        window.addEventListener('confirmar-deposito', async ({detail: datos}) => {
            const component = Livewire.find(datos.componente);
            if (!component || Swal.isVisible()) return;

            const decisiones = {};
            const validarImporte = valor => {
                if (!/^\d{1,6}([.,]\d{1,2})?$/.test(valor) || Number(valor.replace(',', '.')) <= 0) {
                    return 'Ingresa un valor entre $0,01 y $999999,99 con hasta dos decimales.';
                }
            };
            const resumen = document.createElement('div');
            const agregar = texto => {
                const fila = document.createElement('p');
                fila.textContent = texto;
                resumen.appendChild(fila);
            };
            agregar(datos.cliente + ' · Depósito de $' + datos.valor);
            if (datos.reglas.some(regla => !regla.multa)) {
                agregar('Puedes ajustar los retiros en dólares solo para este depósito.');
            }
            for (const regla of datos.reglas) {
                if (!regla.multa) {
                    const fila = document.createElement('label');
                    fila.className = 'd-flex align-items-center justify-content-between gap-2 mb-3 text-start';
                    const concepto = document.createElement('span');
                    concepto.textContent = regla.concepto;
                    const original = document.createElement('small');
                    original.className = 'd-block text-muted';
                    original.textContent = 'Original $' + regla.valor;
                    concepto.appendChild(original);
                    const campo = document.createElement('input');
                    campo.className = 'form-control text-end';
                    campo.style.width = '8rem';
                    campo.inputMode = 'decimal';
                    campo.dataset.regla = regla.id;
                    campo.defaultValue = regla.valor;
                    fila.append(concepto, campo);
                    resumen.appendChild(fila);
                    continue;
                }
                if (regla.multa) {
                    const respuesta = await Swal.fire({
                        title: '¿Cobrar esta multa?',
                        text: datos.cliente + ' · ' + regla.concepto + '. Valor original: $' + regla.valor +
                            '. Ingresa el valor a cobrar solo en esta operación.',
                        type: 'warning',
                        input: 'text',
                        inputValue: regla.valor,
                        inputAttributes: { inputmode: 'decimal', 'aria-label': 'Valor de la multa en dólares' },
                        inputValidator: validarImporte,
                        showCloseButton: true,
                        closeButtonAriaLabel: 'Cerrar y dejar la solicitud pendiente',
                        allowEscapeKey: true,
                        showCancelButton: true,
                        confirmButtonText: 'Sí, cobrar multa',
                        cancelButtonText: 'No cobrar multa',
                        focusConfirm: false,
                        allowOutsideClick: false
                    });
                    if (respuesta.dismiss === Swal.DismissReason.cancel) {
                        decisiones[regla.id] = false;
                    } else if (typeof respuesta.value === 'string') {
                        decisiones[regla.id] = Number(respuesta.value.replace(',', '.')).toFixed(2);
                    } else {
                        return;
                    }
                }
                const importe = decisiones[regla.id];
                agregar(regla.concepto + ' · ' + (importe === false ? 'Sin cobro' : 'Retiro de $' + importe));
            }
            await Swal.fire({
                title: '¿Aprobar esta solicitud?',
                html: resumen,
                type: 'question',
                showCancelButton: true,
                confirmButtonText: 'Sí, aprobar',
                cancelButtonText: 'Cancelar',
                focusCancel: true,
                showLoaderOnConfirm: true,
                allowOutsideClick: () => !Swal.isLoading(),
                allowEscapeKey: () => !Swal.isLoading(),
                preConfirm: async () => {
                    for (const campo of Swal.getPopup().querySelectorAll('input[data-regla]')) {
                        const valor = campo.value.trim();
                        const error = validarImporte(valor);
                        if (error) {
                            Swal.showValidationMessage(error);
                            campo.focus();
                            return false;
                        }
                        decisiones[campo.dataset.regla] = Number(valor.replace(',', '.')).toFixed(2);
                    }
                    try {
                        await component.call('aceptar', datos.id, decisiones, datos.firma);
                    } catch (error) {
                        Swal.showValidationMessage('No se pudo completar la aprobación. Revisa la solicitud antes de intentarlo nuevamente.');
                        return false;
                    }
                }
            });
        });
        //evento escucha cerrar modal
        window.addEventListener('closeModal', event => {
            $('#modalGeneral').modal('hide');
        });
    </script>
@stop
