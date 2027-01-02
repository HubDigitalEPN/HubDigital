@props(['titulo' => 'Seleccionar archivo', 'detalle' => ''])

<label class="hub-file-picker" @if($attributes->has('id')) for="{{ $attributes->get('id') }}" @endif
    x-data="{ archivoElegido: '' }"
    x-on:change="archivoElegido = $event.target.files?.[0]?.name ?? ''"
    x-on:livewire-upload-error="archivoElegido = ''" x-on:livewire-upload-cancel="archivoElegido = ''">
    <input type="file" {{ $attributes->class(['sr-only']) }} />
    <flux:icon name="arrow-up-tray" class="hub-file-picker__icon" aria-hidden="true" />
    <span class="hub-file-picker__body">
        <span>{{ $titulo }}</span>
        <span class="hub-file-picker__detail" role="status" aria-live="polite"
              x-text="archivoElegido || @js($detalle)">{{ $detalle }}</span>
    </span>
</label>
