@extends('layouts.app')
@section('title', 'Cierres contables')
@section('content')
<h1 class="page-header">Cierres contables</h1>
<div class="panel panel-inverse">
    <div class="panel-heading"><h4 class="panel-title"><i class="fa fa-history me-2"></i>Historial de cierres y reaperturas</h4></div>
    <div class="panel-body">
        @if (session('reapertura'))
            <div class="alert alert-success" role="status">{{ session('reapertura') }}</div>
        @endif
        @if (isset($errors) && $errors->any())
            <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
        @endif
        <p>Para cerrar un período, selecciona las fechas en
            <a href="{{ url('/balance-general') }}">Balance general</a> o
            <a href="{{ url('/reportes-resultados') }}">Estado de resultados</a>.</p>
        <div class="table-responsive">
            <table class="table table-striped align-middle">
                <thead><tr><th>Período</th><th>Responsable</th><th>Asientos</th><th>Debe / Haber</th>
                    <th>Resultado</th><th>Reportes guardados</th><th>Estado y acciones</th></tr></thead>
                <tbody>
                    @forelse ($cierres as $c)
                        <tr>
                            <td><strong>#{{ $c->id }} · {{ $c->tipo }} · V{{ $c->version }}</strong><br>{{ $c->inicio }} al {{ $c->fin }}</td>
                            <td>{{ $c->responsable }}<br>{{ $c->cerrado_en }}
                                @if ($c->observaciones)<details><summary>Observaciones</summary>{{ $c->observaciones }}</details>@endif
                            </td>
                            <td>{{ $c->asientos }}</td><td>$ {{ number_format($c->debe, 2) }}<br>$ {{ number_format($c->haber, 2) }}</td>
                            <td>$ {{ number_format($c->resultado, 2) }}</td>
                            <td>
                                @foreach (['balance'=>'balance-general','resultados'=>'reportes-resultados'] as $tipo=>$ruta)
                                    <div class="mb-1"><a href="{{ url($ruta).'?cierre='.$c->id }}">{{ ucfirst($tipo) }}</a>
                                        <a class="btn btn-sm btn-outline-danger" href="{{ url('cierres-contables/'.$c->id.'/'.$tipo) }}">PDF</a></div>
                                @endforeach
                            </td>
                            <td>
                                @if ($c->reversado_en)
                                    <span class="badge bg-secondary">Reversado</span>
                                    <details class="mt-1">
                                        <summary>Ver reapertura</summary>
                                        {{ $c->autor_reversion }} · {{ $c->reversado_en }}
                                        <div style="max-width:22rem;overflow-wrap:anywhere">{{ $c->motivo }}</div>
                                    </details>
                                @else
                                    <span class="badge bg-success">Cerrado</span>
                                    @if (auth()->user()->admin || auth()->user()->permiso_reabrir_periodo)
                                        <form class="mt-2 reabrir-periodo" method="post"
                                              action="{{ url('cierres-contables/'.$c->id.'/reabrir') }}"
                                              data-periodo="#{{ $c->id }} · {{ $c->inicio }} al {{ $c->fin }}">
                                            @csrf
                                            <input type="hidden" name="motivo">
                                            <button type="submit" class="btn btn-outline-danger btn-sm text-nowrap">
                                                <i class="fa fa-unlock me-1"></i> Reversar cierre
                                            </button>
                                        </form>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center py-4">Todavía no hay períodos cerrados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $cierres->links() }}
    </div>
</div>
@endsection
@push('scripts')
<script>
    document.querySelectorAll('.reabrir-periodo').forEach(function (form) {
        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            const respuesta = await Swal.fire({
                icon: 'warning',
                title: '¿Reversar el cierre?',
                text: form.dataset.periodo + '. Podrás modificar los asientos salvo en fechas protegidas por otro cierre. Se conservarán los reportes originales.',
                input: 'textarea',
                inputPlaceholder: 'Motivo de la reapertura (obligatorio)',
                inputAttributes: { maxlength: '1000', 'aria-label': 'Motivo de la reapertura' },
                inputValidator: valor => !valor.trim() && 'Escribe el motivo de la reapertura.',
                showCancelButton: true,
                confirmButtonText: 'Sí, reversar cierre',
                confirmButtonColor: '#c0392b',
                cancelButtonText: 'Cancelar'
            });
            if (!respuesta.value) return;
            form.elements.motivo.value = respuesta.value.trim();
            form.querySelector('button').disabled = true;
            form.submit();
        });
    });
</script>
@endpush
