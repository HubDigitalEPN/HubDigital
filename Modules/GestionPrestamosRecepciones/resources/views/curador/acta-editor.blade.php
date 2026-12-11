<details class="rounded-xl border border-border bg-surface p-4 sm:p-6" @unless($recepcion->actaEmitida) open @endunless>
    <summary class="cursor-pointer font-semibold text-blue-navy">Revisar y editar el acta</summary>
    <form wire:submit="generar" class="mt-4 space-y-4">
        <div class="mx-auto max-w-4xl space-y-5 rounded-sm border border-border bg-white p-4 shadow-sm sm:p-8">
            <div class="flex items-center justify-between gap-4">
                <img src="{{ asset('images/logo-epn.png') }}" alt="Escuela Politécnica Nacional" class="h-12 max-w-[45%] object-contain sm:h-16">
                <img src="{{ asset('images/logo-DB.jpg') }}" alt="Departamento de Biología" class="h-12 max-w-[45%] object-contain sm:h-14">
            </div>
            <p class="text-right text-sm">Quito, @fechaEc($recepcion->actaGeneradaEn ?? $recepcion->verificadoEn, 'd/m/Y')</p>
            <h2 class="text-center text-lg font-semibold">Acta de Recepción-Depósito No. {{ $recepcion->numeroSolicitud }}</h2>

            <fieldset class="grid gap-3 sm:grid-cols-2">
                <legend class="mb-2 font-medium">Destinatario</legend>
                <flux:input wire:model="borrador.destinatario" label="Nombre" maxlength="255" required />
                <flux:input wire:model="borrador.cargo" label="Cargo" maxlength="255" />
                <flux:input class="sm:col-span-2" wire:model="borrador.institucion" label="Institución" maxlength="255" />
            </fieldset>

            <p>De mis consideraciones:</p>
            <flux:textarea wire:model="borrador.introduccion" label="Texto del acta" rows="5" maxlength="3000" required />
            <flux:textarea wire:model="borrador.proyecto" label="Proyecto" rows="2" maxlength="1000" />
            <fieldset class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <legend class="mb-2 font-medium">Material recibido</legend>
                <flux:input wire:model="borrador.grupo" label="Grupo" maxlength="255" />
                <flux:input wire:model="borrador.especimenes" type="number" min="0" max="999999999" label="No. especímenes" />
                <flux:input wire:model="borrador.morfoespecies" type="number" min="0" max="999999999" label="No. morfoespecies" />
                <flux:input wire:model="borrador.lotes" type="number" min="0" max="999999999" label="No. lotes" />
            </fieldset>
            <fieldset class="grid gap-3 sm:grid-cols-2">
                <legend class="mb-2 font-medium">Origen geográfico</legend>
                <flux:input wire:model="borrador.provincia" label="Provincia" maxlength="255" />
                <flux:input wire:model="borrador.localidad" label="Localidad" maxlength="500" />
            </fieldset>
            <flux:textarea wire:model="borrador.nota" label="Nota" rows="2" maxlength="1000" required />
            <p>Atentamente,</p>
            <p class="border-t border-border pt-2 text-sm text-text-secondary">Curaduría · Laboratorio de Invertebrados</p>
        </div>

        <flux:error name="borrador" />
        <div class="flex flex-wrap items-center justify-end gap-3">
            <p wire:dirty class="text-sm text-warning" role="status">Hay cambios pendientes de guardar.</p>
            <flux:button type="submit" variant="primary" icon="document-check" wire:loading.attr="disabled">
                {{ $recepcion->actaEmitida ? 'Guardar nueva versión del PDF' : 'Generar acta final' }}
            </flux:button>
        </div>
    </form>
</details>
