@extends('layouts.app')
@section('title', 'Débito automático')
@section('breadcrumbs1', 'Débito automático')
@section('breadcrumbs2', 'Débito automático')
@section('custom_css_rules')
<style>
    .debitos .table { font-variant-numeric: tabular-nums; font-size: 13px; }
    .debitos .table th, .debitos .table td { padding: .85rem .75rem; vertical-align: middle; }
    .debitos .table th { white-space: nowrap; font-size: 12px; }
    .debitos .table small { display: block; margin-top: .2rem; font-size: 12px; }
    .debitos .importe { text-align: right; white-space: nowrap; font-size: 15px; }
    .debitos .pagos { display: flex; align-items: center; gap: .4rem; justify-content: flex-end; white-space: nowrap; }
    .debitos .pagination { margin: 0; flex-wrap: wrap; }
    @media (max-width: 1100px) {
        .debitos table, .debitos tbody { display: block; }
        .debitos thead { position: absolute; clip-path: inset(100%); }
        .debitos tbody { padding: .75rem; background: var(--bs-light, #f2f4f7); }
        .debitos tbody tr { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); background: var(--bs-white, white); border-radius: .5rem; margin-bottom: .75rem; }
        .debitos .table td { border: 0; padding: .6rem .8rem; overflow-wrap: anywhere; }
        .debitos td[data-label]::before { content: attr(data-label); display: block; font-size: 11px; font-weight: 600; margin-bottom: .25rem; }
        .debitos td:first-child, .debitos td:last-child { grid-column: 1 / -1; }
        .debitos .importe { text-align: left; }
        .debitos .pagos { justify-content: start; flex-wrap: wrap; }
    }
</style>
@stop
@section('content')
    <livewire:debito-automatico.debito-automatico-component />
@endsection
@section('scripts')
    <script>
    //Livewire evento whatsapp
    window.addEventListener('whatsapp', function (event) {
        var data = event.detail;
        var celular = data.telefono;
        var mensaje = data.mensaje;
        var baseUrl = 'https://web.whatsapp.com/send?phone=';
        var formattedPhoneNumber = celular.replace(/\s/g, '');
        var finalUrl = baseUrl + formattedPhoneNumber + '&text=' + encodeURIComponent(mensaje);
        var newWindow = window.open(finalUrl, '_blank', 'width=600,height=600');
        if (!newWindow || newWindow.closed || typeof newWindow.closed == 'undefined') {
            alert('Por favor, permita que se abra la ventana emergente para continuar.');
        }
    });
    window.addEventListener('notificarAccion', function (event) {
        const d = event.detail;
        const dinero = centavos => '$' + (centavos / 100).toFixed(2);
        const ajuste = d.total - d.cuota - d.interes;
        const fila = (nombre, valor) => '<div class="d-flex justify-content-between mb-1"><span>' +
            nombre + '</span><strong>' + dinero(valor) + '</strong></div>';
        const limite = Math.min(d.saldo, d.total);
        const contenido = document.createElement('div');
        contenido.className = 'text-start fs-6';
        contenido.innerHTML = '<p class="text-muted mb-3"></p>' +
            fila('Saldo disponible', d.saldo) + fila('Cuota', d.cuota) +
            (ajuste ? fila(ajuste > 0 ? 'Faltante anterior' : 'Saldo a favor', ajuste) : '') +
            fila('Interés de mora', d.interes) + fila('Total por pagar', d.total) +
            '<label for="valorDebito" class="form-label mt-3 fw-bold">Valor a debitar</label>' +
            '<div class="input-group mb-3"><span class="input-group-text">$</span>' +
            '<input id="valorDebito" class="form-control" inputmode="decimal" autocomplete="off"></div>' +
            '<div class="bg-light rounded p-3" aria-live="polite"></div>';
        contenido.querySelector('p').textContent = (d.socio || '') + ' · Crédito ' + d.credito + ' · Letra #' + d.numero;
        const cuenta = document.createElement('div');
        cuenta.className = 'fw-bold text-dark mt-2';
        cuenta.textContent = 'Cuenta de débito · ' + d.cuenta;
        contenido.querySelector('p').appendChild(cuenta);
        const campo = contenido.querySelector('input');
        const resumen = contenido.lastElementChild;
        const centavos = () => {
            const valor = campo.value.trim().replace(',', '.');
            return /^\d{1,10}(\.\d{1,2})?$/.test(valor) ? Math.round(Number(valor) * 100) : 0;
        };
        campo.value = (Math.max(0, d.total) / 100).toFixed(2);
        function actualizar() {
            const pago = centavos();
            const valido = pago > 0 && pago <= limite;
            campo.classList.toggle('is-invalid', !valido);
            resumen.innerHTML = valido ? fila('Saldo después del débito', d.saldo - pago) +
                fila('Faltante a la siguiente letra', d.total - pago) +
                (pago < d.total ? '<small>Esta letra quedará pagada. Si es la última, se creará otra por el faltante.</small>' : '')
                : (limite <= 0 ? 'No hay saldo o deuda disponible.' : 'Ingresa un valor entre $0.01 y ' + dinero(limite) + '.');
            return valido;
        }
        campo.addEventListener('input', actualizar);
        actualizar();
        Swal.fire({
            title: d.mora ? 'Pago con interés de mora' : 'Pago sin interés de mora',
            html: contenido, focusConfirm: false, showCancelButton: true,
            confirmButtonText: 'Confirmar débito', cancelButtonText: 'Cancelar',
            preConfirm: () => actualizar() ? (centavos() / 100).toFixed(2) : false
        }).then(result => {
            if (result.value) {
                Livewire.emit('debitoAutomatico', d.id, d.customer_tipo_id, d.mora, result.value, d.total);
            }
        });
    });
</script>
    <script>
        //evento escucha cerrar modal
        window.addEventListener('closeModal', event => {
            $('#modalGeneral').modal('hide');
        });
    </script>
@stop
