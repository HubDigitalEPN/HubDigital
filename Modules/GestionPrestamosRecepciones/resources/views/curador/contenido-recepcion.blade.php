<div class="hub-transactional-ui hub-depositos-ui hub-workspace p-4 sm:p-6 space-y-5" data-contenido-recepcion>
    <header>
        <h1 class="text-2xl font-semibold">Contenido recibido · {{ $solicitud->numero }}</h1>
    </header>
    <a class="text-science-blue underline" href="{{ route('prestamos.curador.deposito.revisar', $solicitud->id) }}" wire:navigate>Consultar solicitud y matriz declarada</a>
    @if($solicitud->contenido_validado_en)
        <flux:callout variant="success" heading="Recibida y validada">Contenido cerrado. Curaduría ya puede continuar con el acta final.</flux:callout>
    @else
        <form wire:submit="finalizar" class="space-y-4 rounded-lg border border-border p-4">
            <flux:radio.group wire:model.live="conformidad" label="¿El contenido es correcto y corresponde a lo indicado en la solicitud?">
                <flux:radio value="si" label="Sí" />
                <flux:radio value="no" label="No" />
            </flux:radio.group>

            @if($conformidad === 'no')
                <p role="status" class="text-sm text-text-secondary" data-conformidad-pendiente>
                    La recepción queda pendiente. Puedes cambiar la respuesta después de revisar el contenido.
                </p>
            @endif

            <flux:button type="submit" variant="primary" :disabled="$conformidad === 'no'" wire:loading.attr="disabled">
                Guardar registro validado
            </flux:button>
        </form>
    @endif

    @if($filas->isNotEmpty())
        <x-grid-frame label="Registros detallados anteriores" :client="true">
            <table class="w-full text-sm">
                <caption class="py-2 text-left font-semibold">Registros detallados anteriores</caption>
                <thead>
                    <tr>
                        <th scope="col" class="p-2 text-left">Identificador</th>
                        <th scope="col" class="p-2 text-left">Contenido</th>
                        <th scope="col" class="p-2 text-left">Cantidad</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($filas as $fila)
                        <tr wire:key="contenido-{{ $fila->id }}" class="border-t border-border">
                            <td class="p-2">{{ $fila->identificador }}</td>
                            <td class="p-2">
                                {{ data_get(json_decode($fila->datos_dwc, true), 'scientificName') }}
                                <p>{{ $fila->observaciones }}</p>
                            </td>
                            <td class="p-2 text-center">{{ $fila->cantidad }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-grid-frame>
    @endif
</div>
