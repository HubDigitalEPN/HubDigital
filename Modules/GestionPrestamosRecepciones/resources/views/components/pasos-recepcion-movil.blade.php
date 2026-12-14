@props(['paso'])

<ol class="hub-pasos-recepcion" aria-label="Pasos de recepción">
    @foreach (['Escanear', 'Recibir', 'Validar'] as $etiqueta)
        <li @if($loop->iteration === $paso) aria-current="step" @endif
            @if($loop->iteration < $paso) data-completado @endif>
            @if($loop->iteration < $paso)
                <flux:icon name="check" class="size-3.5" />
            @endif
            {{ $etiqueta }}
        </li>
    @endforeach
</ol>
