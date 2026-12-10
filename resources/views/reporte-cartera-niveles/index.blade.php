@extends('layouts.app')
@section('title', 'Reporte de niveles de cartera')

@section('content')
    <livewire:reporte-cartera-niveles.reporte-cartera-niveles-component />
@endsection

@push('scripts')
<script>
    document.addEventListener('livewire:load', function () {
        const modal = document.getElementById('cartera-bitacora-modal');
        let boton;

        window.addEventListener('cartera-bitacora-abrir', function () {
            boton = document.activeElement;
            bootstrap.Modal.getOrCreateInstance(modal).show();
        });

        modal.addEventListener('hidden.bs.modal', function () {
            Livewire.emit('cerrarBitacora');
            boton?.focus();
        });
    });
</script>
@endpush
