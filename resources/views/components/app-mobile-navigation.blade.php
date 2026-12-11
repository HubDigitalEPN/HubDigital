@props(['entradas'])

@php
    $rutas = collect($entradas)->flatMap(fn ($entrada) => $entrada['ruta'] !== null
        ? [$entrada['ruta']]
        : array_column($entrada['hijos'], 'ruta'));
    $atajo = match (true) {
        $rutas->contains('prestamos.receptor.depositos') => [
            'prestamos.receptor.depositos', 'Recepción', 'qr-code', ['prestamos.receptor.*', 'depositos.ingreso.*'],
        ],
        $rutas->contains('prestamos.investigador.mis-depositos') => [
            'prestamos.investigador.mis-depositos', 'Depósitos', 'archive-box', ['prestamos.investigador.mis-depositos', 'prestamos.investigador.deposito.*'],
        ],
        $rutas->contains('inventario.captura-dwc') => [
            'inventario.captura-dwc', 'Registros', 'clipboard-document-check', ['inventario.captura-dwc'],
        ],
        default => null,
    };
@endphp

<nav class="hub-navegacion-movil" aria-label="Navegación de HubDigital">
    <a href="{{ route('dashboard') }}" wire:navigate @if(request()->routeIs('dashboard')) aria-current="page" @endif>
        <flux:icon name="home" />
        <span>Inicio</span>
    </a>

    @if($atajo)
        <a href="{{ route($atajo[0]) }}" wire:navigate @if(request()->routeIs(...$atajo[3])) aria-current="page" @endif>
            <flux:icon :name="$atajo[2]" />
            <span>{{ $atajo[1] }}</span>
        </a>
    @endif

    <button type="button" x-data x-on:click="$dispatch('flux-sidebar-toggle')" data-flux-sidebar-toggle data-hub-menu-movil
        aria-controls="hub-menu-principal" aria-expanded="false">
        <flux:icon name="squares-2x2" />
        <span>Menú</span>
    </button>

    <button type="button" aria-haspopup="dialog" x-data x-on:click="$flux.modal('account-settings').show()">
        <flux:icon name="user-circle" />
        <span>Cuenta</span>
    </button>
</nav>
