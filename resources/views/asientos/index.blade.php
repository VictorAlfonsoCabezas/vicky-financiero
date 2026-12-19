@extends('layouts.app')
@section('title', 'Asientos contables')
@section('breadcrumbs1', 'Asientos contables')
@section('breadcrumbs2', 'Asientos')
@section('custom_css_rules')
<style>
    .libro-asientos .form-label, .libro-asientos .modal label { font-weight: 600; }
    .libro-asientos .registro-ok { --acento: #008673; --fondo: #def7ef; --texto: #09614f; }
    .libro-asientos .registro-aviso { --acento: #dc9409; --fondo: #fff2cf; --texto: #805200; }
    .libro-asientos .registro-error { --acento: #d53c4d; --fondo: #ffe5e7; --texto: #992433; }
    .libro-asientos .registro { border-left: 4px solid var(--acento); overflow-wrap: anywhere; font-size: 13px; }
    .libro-asientos .estado { background: var(--fondo); color: var(--texto); font-weight: 600; border-radius: 1rem; padding: .2rem .65rem; }
    .libro-asientos .movimientos :is(td, th) { padding: .5rem 1rem; vertical-align: middle; }
    .libro-asientos .movimientos th:nth-child(2) { width: 20%; }
    .libro-asientos .movimientos th:nth-child(3) { width: 12rem; }
    .libro-asientos .importe { width: 10rem; text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .libro-asientos .movimientos tfoot { font-weight: 700; background: rgba(127,140,155,.09); }
    .libro-asientos .movimientos tfoot .importe { font-size: 14px; }
    .libro-asientos .pagination { flex-wrap: wrap; }
    .libro-asientos .modal table { min-width: 720px; }
    .libro-asientos .modal table td { vertical-align: middle; }
    .libro-asientos .modal input[type=number] { width: 7rem; text-align: right; font-variant-numeric: tabular-nums; }
    @media (max-width: 900px) {
        .libro-asientos .movimientos :is(th,td) { padding: .5rem; }
        .libro-asientos .movimientos tr > :first-child { min-width: 12rem; }
        .libro-asientos .movimientos th:nth-child(2) { min-width: 8rem; }
        .libro-asientos .movimientos .importe { min-width: 6rem; }
        .libro-asientos .panel-heading { flex-wrap: wrap; gap: .5rem; }
    }
</style>
@stop
@section('content')
    <livewire:asientos.asientos-component />
@endsection
