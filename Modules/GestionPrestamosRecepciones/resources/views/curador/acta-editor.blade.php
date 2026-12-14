<details class="hub-acta-editor rounded-xl border border-border bg-surface p-4 sm:p-6" wire:key="acta-editor-{{ $originalVersion }}"
    @unless($recepcion->actaEmitida) open @endunless x-data
    x-init="if (matchMedia('(max-width: 767px)').matches) $el.open = true"
    x-on:resize.window="if (matchMedia('(max-width: 767px)').matches) $el.open = true">
    <summary class="cursor-pointer font-semibold text-blue-navy">Revisar y editar el acta</summary>
    <x-hoja-accion-movil id="hub-borrador-acta" titulo="Borrador del acta">
    <form wire:submit="generar" class="hub-acta-editor__form mt-4 space-y-4" x-data="hubEditorActaMovil()"
        x-on:invalid.capture="mostrarCampoInvalido($event.target)">
        <div class="hub-hoja-movil__contenido" x-ref="editorContenido">
        <p class="hub-acta-editor__paso hub-etapa-movil--solo-telefono" x-ref="editorPaso" tabindex="-1"
            x-text="`Sección ${paso} de ${pasos.length} · ${pasos[paso - 1]}`"></p>
        <div class="hub-acta-editor__papel mx-auto max-w-4xl space-y-5 rounded-sm border border-border bg-white p-4 shadow-sm sm:p-8">
            <div class="hub-etapa-movil--solo-escritorio flex items-center justify-between gap-4">
                <img src="{{ asset('images/logo-epn.png') }}" alt="Escuela Politécnica Nacional" class="h-12 max-w-[45%] object-contain sm:h-16">
                <img src="{{ asset('images/logo-DB.jpg') }}" alt="Departamento de Biología" class="h-12 max-w-[45%] object-contain sm:h-14">
            </div>
            <p class="hub-etapa-movil--solo-escritorio text-right text-sm">Quito, @fechaEc($recepcion->actaGeneradaEn ?? $recepcion->verificadoEn, 'd/m/Y')</p>
            <h2 class="hub-etapa-movil--solo-escritorio text-center text-lg font-semibold">Acta de Recepción-Depósito No. {{ $recepcion->numeroSolicitud }}</h2>

            <fieldset class="grid gap-3 sm:grid-cols-2" data-paso-borrador="1" x-bind:data-activo="String(paso === 1)">
                <legend class="mb-2 font-medium">Destinatario</legend>
                <flux:input wire:model="borrador.destinatario" label="Nombre" maxlength="255" required />
                <flux:input wire:model="borrador.cargo" label="Cargo" maxlength="255" />
                <flux:input class="sm:col-span-2" wire:model="borrador.institucion" label="Institución" maxlength="255" />
            </fieldset>

            <div class="space-y-3" data-paso-borrador="2" x-bind:data-activo="String(paso === 2)">
                <p class="hub-etapa-movil--solo-escritorio">De mis consideraciones:</p>
                <flux:textarea wire:model="borrador.introduccion" label="Texto del acta" rows="5" maxlength="3000" required />
                <flux:textarea wire:model="borrador.proyecto" label="Proyecto" rows="2" maxlength="1000" />
            </div>
            <fieldset class="hub-acta-editor__material grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-paso-borrador="3" x-bind:data-activo="String(paso === 3)">
                <legend class="mb-2 font-medium">Material recibido</legend>
                <flux:input wire:model="borrador.grupo" label="Grupo" maxlength="255" />
                <flux:input wire:model="borrador.especimenes" type="number" min="0" max="999999999" label="No. especímenes" />
                <flux:input wire:model="borrador.morfoespecies" type="number" min="0" max="999999999" label="No. morfoespecies" />
                <flux:input wire:model="borrador.lotes" type="number" min="0" max="999999999" label="No. lotes" />
            </fieldset>
            <div class="space-y-4" data-paso-borrador="4" x-bind:data-activo="String(paso === 4)">
                <fieldset class="grid gap-3 sm:grid-cols-2">
                    <legend class="mb-2 font-medium">Origen geográfico</legend>
                    <flux:input wire:model="borrador.provincia" label="Provincia" maxlength="255" />
                    <flux:input wire:model="borrador.localidad" label="Localidad" maxlength="500" />
                </fieldset>
                <flux:textarea wire:model="borrador.nota" label="Nota" rows="2" maxlength="1000" required />
            </div>
            <p class="hub-etapa-movil--solo-escritorio">Atentamente,</p>
            <p class="hub-etapa-movil--solo-escritorio border-t border-border pt-2 text-sm text-text-secondary">Curaduría · Laboratorio de Invertebrados</p>
        </div>
            @if($errors->any())
                <p class="hub-acta-editor__error text-sm text-error" role="alert">{{ $errors->first() }}</p>
            @endif
        </div>
        <div class="hub-hoja-movil__pie flex flex-wrap items-center justify-end gap-3">
            <p wire:dirty class="hub-etapa-movil--solo-escritorio text-sm text-warning" role="status">Hay cambios pendientes de guardar.</p>
            <flux:button type="button" class="hub-etapa-movil--solo-telefono" x-cloak x-show="paso > 1" x-on:click="cambiarPaso(paso - 1)">Atrás</flux:button>
            <flux:button type="button" variant="primary" class="hub-etapa-movil--solo-telefono" x-cloak x-show="paso < pasos.length" x-on:click="avanzar()">Continuar</flux:button>
            <flux:button type="submit" variant="primary" icon="document-check" wire:loading.attr="disabled"
                class="hub-acta-editor__guardar" x-bind:data-paso-final="String(paso === pasos.length)">
                <span class="hub-etapa-movil--solo-escritorio">{{ $recepcion->actaEmitida ? 'Guardar nueva versión del PDF' : 'Generar acta final' }}</span>
                <span class="hub-etapa-movil--solo-telefono">{{ $recepcion->actaEmitida ? 'Guardar versión' : 'Generar PDF' }}</span>
            </flux:button>
        </div>
    </form>
    </x-hoja-accion-movil>
</details>
