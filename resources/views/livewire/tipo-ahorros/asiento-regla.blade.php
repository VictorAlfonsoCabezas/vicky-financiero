<label for="{{ $campo }}" class="form-label">{{ $etiqueta ?? 'Configuración de asiento contable' }} (opcional)</label>
<select class="form-select form-select-sm" id="{{ $campo }}" wire:model="{{ $campo }}">
    <option value="">Sin vincular</option>
    @if ($seleccion && !$asientos->has($seleccion))
        <option value="{{ $seleccion }}" disabled>Configuración no disponible</option>
    @endif
    @foreach ($asientos as $idAsiento => $nombreAsiento)
        <option value="{{ $idAsiento }}">{{ $nombreAsiento }}</option>
    @endforeach
</select>
@error($campo) <div class="text-danger">{{ $message }}</div> @enderror
@if ($seleccion && $asientos->has($seleccion))
    <details class="mt-2" wire:key="vista-{{ $campo }}-{{ $seleccion }}">
        <summary class="text-primary" style="cursor:pointer">Ver cuentas del Debe y Haber</summary>
        <div class="row g-2 mt-1">
            @foreach ([1 => 'Debe', 0 => 'Haber'] as $lado => $tituloLado)
                <div class="col-md-6">
                    <strong>{{ $tituloLado }}</strong>
                    @forelse ($lineas->get($seleccion, collect())->where('debe_haber', $lado) as $linea)
                        <div>
                            @if ($linea->planCuentas)
                                {{ $linea->planCuentas->codigo }} · {{ $linea->planCuentas->nombre }}
                                @if (!$linea->planCuentas->status) (inactiva) @endif
                            @else
                                Cuenta no disponible
                            @endif
                        </div>
                    @empty
                        <div class="text-muted">Sin cuentas configuradas</div>
                    @endforelse
                </div>
            @endforeach
        </div>
    </details>
@endif
