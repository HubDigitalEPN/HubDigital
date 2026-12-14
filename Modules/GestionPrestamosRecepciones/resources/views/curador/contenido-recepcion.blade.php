<div class="hub-transactional-ui hub-depositos-ui hub-workspace hub-contenido-flujo p-4 sm:p-6 space-y-5" data-contenido-recepcion>
    <header>
        @unless($solicitud->contenido_validado_en)
            <p class="hub-etapa-movil__progreso hub-etapa-movil--solo-telefono">Paso 3 de 3 · Validación</p>
        @endunless
        <h1 class="text-2xl font-semibold">Contenido recibido<span class="hub-etapa-movil--solo-escritorio"> · {{ $solicitud->numero }}</span></h1>
        <p class="hub-etapa-movil--solo-telefono text-text-secondary">{{ $solicitud->numero }}</p>
    </header>
    <a class="hub-contenido-consulta text-science-blue underline" href="{{ route('prestamos.curador.deposito.revisar', $solicitud->id) }}" wire:navigate>Consultar solicitud y matriz declarada</a>
    @if($discrepancia && ! $solicitud->contenido_validado_en)
        <flux:callout variant="warning" heading="Discrepancia registrada" icon="exclamation-triangle" role="status" data-discrepancia-registrada>
            <p class="whitespace-pre-wrap break-words">{{ $discrepancia['motivo'] }}</p>
            <p>El contenido está pendiente de validación.</p>
        </flux:callout>
    @endif
    @if($solicitud->contenido_validado_en)
        <flux:callout variant="success" heading="Recibida y validada">Contenido cerrado. Curaduría ya puede continuar con el acta final.</flux:callout>
        @if($discrepancia)
            <details class="hub-contenido-observacion rounded-lg border border-border p-4" data-discrepancia-registrada>
                <summary class="cursor-pointer font-semibold">Consultar observación registrada</summary>
                <p class="mt-2 whitespace-pre-wrap break-words">{{ $discrepancia['motivo'] }}</p>
            </details>
        @endif
    @else
        <form wire:submit="finalizar" class="hub-contenido-form space-y-4 rounded-lg border border-border p-4">
            <flux:radio.group class="hub-contenido-respuestas" wire:model.live="conformidad" label="¿El contenido es correcto y corresponde a lo indicado en la solicitud?">
                <flux:radio value="si" label="Sí" />
                <flux:radio value="no" label="No" />
            </flux:radio.group>

            @if($conformidad === 'no')
                <flux:field>
                    <flux:label>Observación de la discrepancia</flux:label>
                    <div class="flex items-start gap-2">
                        <div class="min-w-0 flex-1">
                            <flux:textarea wire:model="observacion" rows="3" maxlength="3000" required />
                        </div>
                        <x-catalogo-ayuda campo="observacion-recepcion" :detalle="[
                            'titulo' => 'Observación de la discrepancia',
                            'descripcion' => 'Describe la diferencia entre el material recibido y lo declarado en la solicitud.',
                            'ejemplo' => 'La solicitud declara tres lotes y se recibieron dos.',
                            'regla' => 'La observación queda en el historial de la entrega.',
                        ]" />
                    </div>
                    <flux:error name="observacion" />
                </flux:field>
            @endif

            <flux:button type="submit" variant="primary" class="w-full sm:w-auto" wire:loading.attr="disabled">
                {{ $conformidad === 'no' ? 'Guardar discrepancia' : 'Guardar registro validado' }}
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
