@props(['entradas', 'rutas'])

@php
    use App\Enums\RolUsuario;

    $atajos = [
        'prestamos.receptor.depositos' => ['Recepción', 'qr-code', ['prestamos.receptor.*', 'depositos.ingreso.*']],
        'prestamos.investigador.mis-depositos' => ['Depósitos', 'archive-box', ['prestamos.investigador.mis-depositos', 'prestamos.investigador.deposito.*']],
        'prestamos.curador.depositos' => ['Revisión', 'clipboard-document-check', ['prestamos.curador.depositos', 'prestamos.curador.deposito.*']],
        'prestamos.investigador.mis-prestamos' => ['Préstamos', 'document-text', ['prestamos.investigador.mis-prestamos', 'prestamos.investigador.prestamo.*']],
        'inventario.captura-dwc' => ['Registros', 'clipboard-document-check', ['inventario.captura-dwc']],
    ];

    $rutaPreferida = match (auth()->user()->rolActivo()) {
        RolUsuario::AYUDANTE_CURADOR => 'prestamos.receptor.depositos',
        RolUsuario::DEPOSITANTE => 'prestamos.investigador.mis-depositos',
        RolUsuario::CURADOR => 'prestamos.curador.depositos',
        RolUsuario::PRESTAMISTA => 'prestamos.investigador.mis-prestamos',
        RolUsuario::PASANTE => 'inventario.captura-dwc',
        default => null,
    };
    $rutaAtajo = $rutas->contains($rutaPreferida) ? $rutaPreferida : $rutas->first(fn ($ruta) => isset($atajos[$ruta]));
@endphp

<div x-data="{ menuAbierto: false }" x-on:resize.window="if (!matchMedia('(max-width: 767px)').matches && menuAbierto) $refs.menu.close()">
    <nav class="hub-navegacion-movil" aria-label="Navegación de HubDigital">
        @if($rutas->contains('home'))
            <a href="{{ route('home') }}">
                <flux:icon name="globe-alt" />
                <span>Portal</span>
            </a>
        @endif
        @if($rutas->contains('dashboard'))
            <a href="{{ route('dashboard') }}" wire:navigate @if(request()->routeIs('dashboard')) aria-current="page" @endif>
                <flux:icon name="home" />
                <span>Inicio</span>
            </a>
        @endif

        @if($rutaAtajo)
            @php([$nombre, $icono, $activas] = $atajos[$rutaAtajo])
            <a href="{{ route($rutaAtajo) }}" wire:navigate @if(request()->routeIs(...$activas)) aria-current="page" @endif>
                <flux:icon :name="$icono" />
                <span>{{ $nombre }}</span>
            </a>
        @endif

        <button type="button" data-hub-menu-movil aria-haspopup="dialog" aria-controls="hub-menu-movil"
            x-bind:aria-expanded="menuAbierto" x-on:click="$refs.menu.showModal(); menuAbierto = true">
            <flux:icon name="bars-3" />
            <span>Menú</span>
        </button>

        <button type="button" aria-haspopup="dialog" x-on:click="$dispatch('hub-cuenta-menu'); $flux.modal('account-settings').show()">
            <flux:icon name="user-circle" />
            <span>Cuenta</span>
        </button>
    </nav>

    <dialog id="hub-menu-movil" class="hub-menu-movil hub-hoja-movil" aria-labelledby="hub-menu-movil-titulo" x-ref="menu"
        x-on:click.self="$el.close()" x-on:close="menuAbierto = false">
        <div class="hub-hoja-movil__cabecera"><h2 id="hub-menu-movil-titulo">Menú</h2></div>

        <nav class="hub-menu-movil__lista hub-hoja-movil__contenido" aria-label="Secciones de HubDigital"
            x-on:click="if ($event.target.closest('a')) $refs.menu.close()">
            @foreach($entradas as $entrada)
                @if($entrada['ruta'])
                    <a class="hub-menu-movil__fila" href="{{ route($entrada['ruta']) }}" wire:navigate
                        @if(request()->routeIs(...$entrada['activas'])) aria-current="page" @endif>
                        <flux:icon :name="$entrada['icono']" />
                        <span>{{ $entrada['texto'] }}</span>
                    </a>
                @else
                    @php($activas = array_merge(...array_column($entrada['hijos'], 'activas')))
                    <details class="hub-menu-movil__grupo" @if(request()->routeIs(...$activas)) open @endif>
                        <summary class="hub-menu-movil__fila">
                            <flux:icon :name="$entrada['icono']" />
                            <span>{{ $entrada['texto'] }}</span>
                            <flux:icon name="chevron-down" class="hub-menu-movil__flecha" />
                        </summary>
                        @foreach($entrada['hijos'] as $hijo)
                            <a class="hub-menu-movil__fila hub-menu-movil__hijo" href="{{ route($hijo['ruta']) }}" wire:navigate
                                @if(request()->routeIs(...$hijo['activas'])) aria-current="page" @endif>
                                <flux:icon :name="$hijo['icono']" />
                                <span>{{ $hijo['texto'] }}</span>
                            </a>
                        @endforeach
                    </details>
                @endif
            @endforeach
        </nav>

        <div class="hub-hoja-movil__pie">
            <button class="hub-hoja-movil__cerrar" type="button" x-on:click="$refs.menu.close()" aria-label="Cerrar menú">Cerrar</button>
        </div>
    </dialog>
</div>
