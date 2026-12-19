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
        var id = event.detail.id;
        var customer_tipo_id = event.detail.customer_tipo_id;
        var mora = event.detail.mora;
        var letra = event.detail.letra;
        var cabecera = event.detail.cabecera;

        Swal.fire({
            title: mora ? 'Confirmar pago con interés' : 'Confirmar pago sin interés',
            text: '¿Deseas pagar la cuota #' + letra.numero_cuota + ' de ' + cabecera.customer_name + '?',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Aceptar',
            cancelButtonText: 'Cancelar'
        }).then((result) => {
            if (result.value) {
                Livewire.emit('debitoAutomatico', id, customer_tipo_id, mora);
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
