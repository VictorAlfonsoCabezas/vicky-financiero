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
    .editor-asiento { border: 0; border-radius: .75rem; overflow: hidden; font-size: 13px; }
    .editor-asiento .modal-header { background: #263442; color: white; padding: 1rem 1.35rem; }
    .editor-asiento .modal-header small { color: #ade7de; letter-spacing: .13em; font-weight: 600; font-size: 10px; }
    .editor-asiento .modal-title { font-size: 18px; color: inherit; }
    .editor-asiento .icono-libro { padding: .75rem; line-height: 1; background: #087f78; border-radius: .55rem; margin-right: .85rem; font-size: 18px; }
    .editor-asiento .modal-body { background: #f1f4f7; padding: 1.2rem; }
    .editor-asiento .bloque-asiento { background: white; padding: 1.1rem; border-radius: .6rem; border: 1px solid #dce3eb; color: #35465a; }
    .editor-asiento h5 { font-size: 15px; margin-bottom: 1rem; color: #263442; }
    .editor-asiento h5 i, .editor-asiento .nombre-cuenta strong { color: #05746d; }
    .editor-asiento .resultados-cuentas { max-height: 13rem; overflow-y: auto; margin-top: .4rem; }
    .editor-asiento .linea-asiento { display: grid; grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr) 10rem 11rem auto; align-items: end; gap: 1rem; padding: 1rem 0; }
    .editor-asiento .linea-asiento + .linea-asiento { border-top: 1px solid #e1e7ed; }
    .editor-asiento .linea-asiento:last-child { padding-bottom: 0; }
    .editor-asiento .linea-asiento > div { min-width: 0; }
    .editor-asiento .linea-asiento label, .editor-asiento .linea-asiento span.d-block { font-size: 12px; margin-bottom: .35rem; }
    .editor-asiento .nombre-cuenta { align-self: center; overflow-wrap: anywhere; }
    .editor-asiento .linea-asiento :is(.btn,.form-control,.form-select) { min-height: 36px; }
    .editor-asiento .modal-footer { background: white; padding: .8rem 1.2rem; }
    .editor-asiento .balance-asiento { display: flex; gap: 1.75rem; color: #465870; font-variant-numeric: tabular-nums; }
    .editor-asiento .balance-asiento strong { display: block; font-size: 16px; }
    @media (max-width: 1199px) {
        .editor-asiento .linea-asiento { grid-template-columns: 1fr 1fr auto; gap: .8rem; }
        .editor-asiento .nombre-cuenta { grid-column: 1 / 3; }
        .editor-asiento .quitar-cuenta { grid-area: 1 / 3; }
        .editor-asiento .centro-asiento { grid-column: 1 / -1; }
        .editor-asiento .linea-asiento > div:nth-child(4) { grid-column: 2 / -1; }
        .editor-asiento .balance-asiento { width: 100%; justify-content: space-between; gap: .5rem; margin-bottom: .75rem; }
    }
    @media (max-width: 767px) {
        .editor-asiento .modal-body, .editor-asiento .modal-footer, .editor-asiento .bloque-asiento { padding: .75rem; }
        .editor-asiento .balance-asiento strong { font-size: 13px; overflow-wrap: anywhere; }
        .editor-asiento .linea-asiento { grid-template-columns: minmax(8rem, 1fr) minmax(0, 1fr) auto; }
        .editor-asiento .btn-group .btn { padding-inline: .35rem; }
    }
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
