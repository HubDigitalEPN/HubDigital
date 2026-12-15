@php
    $rol = auth()->user()->rolActivo();
    $navegacion = app(\App\Support\MenuLateral::class);
    $menu = $navegacion->paraDispositivo($navegacion->visiblePara($rol), 'movil');
    $rutas = collect($menu)->flatMap(fn ($entrada) => $entrada['ruta'] !== null
        ? [$entrada['ruta']]
        : array_column($entrada['hijos'], 'ruta'));
@endphp

<section class="hub-inicio-movil" aria-labelledby="hub-inicio-movil-titulo">
    <h1 id="hub-inicio-movil-titulo">Inicio</h1>
    @if($rutas->contains('prestamos.receptor.depositos'))
        <a class="hub-inicio-movil__principal" href="{{ route('prestamos.receptor.depositos') }}" wire:navigate>
            <flux:icon name="qr-code" />
            <span>
                <strong>Recepción física</strong>
                @if(app(\App\Support\AccesoMenu::class)->permite('prestamos.receptor.depositos', 'recibir'))
                    <small>Escanea el QR para verificar el lote</small>
                @endif
            </span>
            <flux:icon name="chevron-right" class="size-5" />
        </a>
    @endif
    @if($rutas->contains('prestamos.curador.depositos'))
        <div>
            <h2>Gestión de depósitos</h2>
            <a href="{{ route('prestamos.curador.depositos') }}" wire:navigate>
                <flux:icon name="document-text" />
                <span><strong>Revisión documental y actas</strong></span>
                <flux:icon name="chevron-right" class="size-5" />
            </a>
        </div>
    @endif
</section>
