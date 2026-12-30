@php
    use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\EstadoSolicitudDeposito;

    $actaDisponible = $recepcion?->actaDisponibleParaDepositante() ?? false;
    $estadoRecepcion = $deposito->recepcion_qr_en ? null : $recepcion?->estado;
    $recepcionBadge = match($estadoRecepcion) {
        null => null,
        'Verificado Físicamente' => ['green', 'Recibido físicamente'],
        'Verificado con Observaciones' => ['amber', 'Recibido con observaciones'],
        'Recepción Suspendida' => ['red', 'Recepción suspendida'],
        default => ['sky', 'En recepción'],
    };
@endphp

<tr wire:key="mis-depositos-fila-{{ $deposito->id }}">
    <td data-grid-action>
        <x-catalogo-menu-fila :id="'acciones-deposito-'.$deposito->id" :etiqueta="$deposito->numero">
            <a role="menuitem" wire:navigate href="{{ route('prestamos.investigador.deposito.detalle', $deposito->id) }}">
                <flux:icon name="eye" /> Ver detalle
            </a>
            @if($deposito->estado === EstadoSolicitudDeposito::RequiereCorreccion->value)
                <a role="menuitem" wire:navigate href="{{ route('prestamos.investigador.deposito.corregir', $deposito->id) }}">
                    <flux:icon name="pencil-square" /> Corregir
                </a>
            @endif
            @if($actaDisponible)
                <a role="menuitem" href="{{ route('prestamos.deposito.acta-recepcion', $deposito->id) }}" target="_blank" rel="noopener">
                    <flux:icon name="document-arrow-down" /> Descargar acta
                </a>
            @endif
        </x-catalogo-menu-fila>
    </td>
    <td class="font-mono text-xs">{{ $deposito->numero }}</td>
    <td>
        <div class="flex flex-wrap gap-1">
            <flux:badge :variant="$badgeVariant($deposito->estado)" size="sm" class="max-w-full whitespace-normal!">{{ $deposito->estadoPresentacion() }}</flux:badge>
            @if($recepcionBadge)
                <flux:badge :color="$recepcionBadge[0]" size="sm" class="max-w-full whitespace-normal!">{{ $recepcionBadge[1] }}</flux:badge>
            @endif
        </div>
    </td>
    <td>{{ $deposito->tipo_tramite }}</td>
    <td>{{ $deposito->provincia_origen ?? $deposito->origen_recoleccion ?: '—' }}</td>
    <td>{{ $deposito->grupo_animal ?: '—' }}</td>
    <td data-grid-sort-value="{{ $deposito->created_at->toDateString() }}">{{ $deposito->created_at->format('d/m/Y') }}</td>
    <td>
        @if($actaDisponible)
            <flux:badge color="green" size="sm" icon="document-check" class="max-w-full whitespace-normal!">Acta disponible</flux:badge>
        @else
            —
        @endif
    </td>
</tr>
