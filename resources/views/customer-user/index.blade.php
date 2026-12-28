@extends('layouts.app')
@section('breadcrumbs1', 'Usuarios de clientes')
@section('breadcrumbs2', 'Usuarios de clientes')

@section('content')
    <livewire:customer-user.customer-user-component />
@endsection

@section('scripts')
<script>
    window.addEventListener('abrirUsuario', () => $('#modalGeneral').modal('show'));
    window.addEventListener('closeModal', () => $('#modalGeneral').modal('hide'));

    document.getElementById('usuarios-clientes').addEventListener('click', async function (event) {
        const boton = event.target.closest('[data-restablecer]');
        if (!boton) return;

        const clienteId = boton.dataset.clienteId;
        const respuesta = await Swal.fire({
            type: 'warning',
            title: '¿Restablecer la clave?',
            text: 'La clave actual de ' + boton.dataset.restablecer +
                ' dejará de funcionar. Se abrirá WhatsApp Web para que envíes la nueva clave.',
            showCancelButton: true,
            confirmButtonText: 'Sí, restablecer clave',
            cancelButtonText: 'Cancelar',
            focusCancel: true,
            allowOutsideClick: false
        });
        if (respuesta.value === true) {
            Livewire.find(this.getAttribute('wire:id')).call('enviarClaveWhatsapp', clienteId);
        }
    });

    //Livewire evento whatsapp
    window.addEventListener('whatsapp', function(event) {
        var data = event.detail;
        var celular = data.telefono;
        var mensaje = data.mensaje;
        var baseUrl = 'https://web.whatsapp.com/send?phone=';
        var formattedPhoneNumber = celular.replace(/\s/g, '');
        var finalUrl = baseUrl + formattedPhoneNumber + '&text=' + encodeURIComponent(mensaje);
        var newWindow = window.open(finalUrl, '_blank', 'width=600,height=600');
        if (!newWindow || newWindow.closed || typeof newWindow.closed == 'undefined') {
            Swal.fire({
                type: 'warning',
                title: 'No se pudo abrir WhatsApp',
                text: 'La clave ya cambió. Abre WhatsApp Web para enviar la nueva clave.',
                confirmButtonText: 'Abrir WhatsApp Web',
                showCancelButton: true,
                cancelButtonText: 'Cerrar'
            }).then(function (respuesta) {
                if (respuesta.value === true) window.open(finalUrl, '_blank', 'noopener');
            });
        }
    });
</script>
@endsection
