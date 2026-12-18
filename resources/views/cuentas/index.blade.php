@extends('layouts.app')
@section('title', 'Cuentas')
@section('custom_css_rules')
<link href="{{ asset('css/savings.css') }}" rel="stylesheet">
@stop
@section('content')
<livewire:cuentas.cuentas-component :customer_id="$id" />
@endsection
@section('scripts')
<script>
    window.addEventListener('closeModal', () => {
        document.querySelectorAll('.savings-module .modal.show').forEach(modal => {
            bootstrap.Modal.getInstance(modal)?.hide();
        });
    });
</script>
@stop
