@props(['id', 'titulo', 'ocupado' => 'false'])

<dialog id="{{ $id }}" open wire:ignore.self aria-labelledby="{{ $id }}-titulo"
    {{ $attributes->class('hub-hoja-movil hub-hoja-accion') }}
    x-data="hubHojaAccionMovil()"
    x-on:hub-abrir-hoja.window="if ($event.detail.id === $el.id) abrir()"
    x-on:resize.window="sincronizar()"
    x-bind:aria-busy="{{ $ocupado }}"
    x-on:cancel="if ({{ $ocupado }}) $event.preventDefault()">
    <header class="hub-hoja-movil__cabecera">
        <h2 id="{{ $id }}-titulo" x-ref="accionTitulo" tabindex="-1">{{ $titulo }}</h2>
        <button type="button" class="hub-hoja-movil__cerrar"
            x-on:click="$el.closest('dialog').close()"
            x-bind:disabled="{{ $ocupado }}">Cerrar</button>
    </header>
    {{ $slot }}
</dialog>
