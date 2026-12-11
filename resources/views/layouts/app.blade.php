<x-layouts::app.sidebar :title="$title ?? null">
    @php
        $pieAlFondo = request()->routeIs('admin.catalogos', 'admin.matrices', 'admin.accesos', 'admin.usuarios', 'admin.botones', 'admin.menu-lateral');
        $accesosPantalla = app(\App\Support\PermisosPantalla::class)->contexto();
        $inicioTecnico = request()->routeIs('dashboard') && auth()->user()->rolActivo() === \App\Enums\RolUsuario::AYUDANTE_CURADOR;
    @endphp
    <flux:main :class="$pieAlFondo ? 'flex flex-col' : ''" :data-accesos-pantalla="$accesosPantalla['ruta']" :data-accesos-modos="$accesosPantalla['modos']">
        <x-app-breadcrumbs />
        @if($inicioTecnico)
            <x-tecnico-inicio-movil />
        @endif
        @if($inicioTecnico && \App\Support\BotonesSistema::permitido('panel.curador'))
            <div class="hub-resumen-tecnico" x-data="{ abierto: false }">
                <button class="hub-resumen-tecnico__control" type="button" x-on:click="abierto = !abierto"
                    x-bind:aria-expanded="abierto" aria-controls="hub-resumen-curatorial">
                    Resumen de curaduría
                    <flux:icon name="chevron-down" class="size-5" />
                </button>
                <div class="hub-resumen-tecnico__contenido" id="hub-resumen-curatorial" data-abierto="false" x-bind:data-abierto="abierto ? 'true' : 'false'">
                    {{ $slot }}
                </div>
            </div>
        @else
            {{ $slot }}
        @endif
        @unless(request()->routeIs('admin.contenidos'))
            <div class="hub-informacion-escritorio {{ $pieAlFondo ? 'mt-auto pt-4' : 'mt-8' }}"><x-platform-footer /></div>
        @endunless
    </flux:main>
</x-layouts::app.sidebar>
