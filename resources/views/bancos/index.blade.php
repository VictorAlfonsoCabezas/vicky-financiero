@extends('layouts.app')
@section('custom_css_rules')
    <style>
        .bancos-lista td { vertical-align: middle; padding-block: .85rem; }
        .bancos-lista .banco-icono { width: 36px; height: 36px; background: rgba(52,143,226,.12); }
        @media (max-width: 767.98px) {
            .bancos-lista thead { display: none; }
            .bancos-lista tr { display: grid; grid-template-columns: 1fr auto; padding: .75rem 1rem; border-bottom: 1px solid var(--bs-border-color, #dee2e6); }
            .bancos-lista td { grid-column: 1 / -1; border: 0; padding: .35rem 0; overflow-wrap: anywhere; }
            .bancos-lista td[data-label]::before { content: attr(data-label); display: block; color: var(--bs-secondary-color, #68737f); font-size: .8rem; }
            .bancos-lista td.banco-estado { grid-column: 1; align-self: center; }
            .bancos-lista td.banco-acciones { grid-column: 2; }
        }
    </style>
@stop
@section('content')
    <livewire:bancos.bancos-component />
@endsection
@section('scripts')
    <script>
        window.addEventListener('openModal', () => bootstrap.Modal.getOrCreateInstance(document.getElementById('modalGeneral')).show());
        window.addEventListener('closeModal', () => bootstrap.Modal.getOrCreateInstance(document.getElementById('modalGeneral')).hide());
    </script>
@stop
