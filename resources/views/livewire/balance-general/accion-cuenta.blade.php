<td class="text-end text-nowrap">
    @if ($archivo)
        Debe $ {{ number_format($plan->debe, 2) }} · Haber $ {{ number_format($plan->haber, 2) }}
    @else
    <button type="button" class="btn btn-sm btn-white" wire:click="abrirDetalleBalance({{ $plan->id }})"
        wire:loading.attr="disabled" wire:target="abrirDetalleBalance" aria-haspopup="dialog"
        aria-label="Ver detalle de {{ $plan->codigo }} {{ $plan->nombre }}">
        <i class="fa fa-list-alt me-1" aria-hidden="true"></i> Ver detalle
    </button>
    @endif
</td>
