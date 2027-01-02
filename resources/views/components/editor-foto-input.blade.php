@props([
    'id', 'modelo',
    'etiqueta' => 'Fotografía',
    'accion' => 'Elegir fotografía',
    'sinArchivo' => 'Ninguna foto seleccionada',
    'accept' => 'image/jpeg,image/png,image/webp,image/avif',
])

<div class="space-y-2" x-data="{ nombre: '' }"
    x-init="$watch(() => $wire.$get(@js($modelo)), foto => { if (foto == null || foto === '') nombre = '' })">
    <p id="{{ $id }}-etiqueta" class="text-sm font-semibold">{{ $etiqueta }}</p>
    <div class="hub-file-picker">
        <div class="min-w-0 shrink-0">
            <input id="{{ $id }}" type="file" class="sr-only" wire:model="{{ $modelo }}"
                accept="{{ $accept }}"
                aria-describedby="{{ $id }}-etiqueta {{ $id }}-seleccion"
                x-on:change="nombre = $event.target.files[0]?.name ?? ''"
                x-on:livewire-upload-error="nombre = ''" x-on:livewire-upload-cancel="nombre = ''">
            <label for="{{ $id }}" class="hub-file-picker__hit inline-flex items-center gap-3">
                <flux:icon name="arrow-up-tray" class="hub-file-picker__icon" aria-hidden="true" />
                {{ $accion }}
            </label>
        </div>
        <span id="{{ $id }}-seleccion" role="status" aria-atomic="true" class="hub-file-picker__detail min-w-0"
            x-text="nombre || @js($sinArchivo)">{{ $sinArchivo }}</span>
    </div>
</div>
