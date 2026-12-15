<!DOCTYPE html>
@php($navegacion = static fn (string $clave): string => \App\Support\PortalCopy::text('navegacion.'.$clave))
@php($vistaEditorial = request()->query('_editor') === '1' && request()->user()?->esCurador())
@php($mostrarChat = !$vistaEditorial && \App\Support\DisponibilidadChatPortal::habilitado())
<html lang="es" data-portal-theme="light">
<head>
    @include('partials.head', ['portalClaro' => true, 'title' => request()->routeIs('portal.catalogo') ? \App\Support\PortalCopy::text('catalogo.titulo_pagina') : $title])
    @if(request()->routeIs('home'))<link rel="preload" href="{{ \App\Support\FotosEditoriales::url('inicio') }}" as="image" fetchpriority="high">@endif
    @if(request()->routeIs('portal.catalogo'))<link rel="preload" href="{{ route('portal.pwa-arranque') }}" as="script">@endif
</head>
<body class="portal-publico flex min-h-screen flex-col bg-white text-text-primary antialiased">
    <x-estado-conectividad />
    <a href="#contenido-principal" class="sr-only z-[100] rounded-md bg-white px-4 py-3 font-semibold text-blue-navy focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:ring-2 focus:ring-science-blue">
        {{ $navegacion('saltar_contenido') }}
    </a>

    <header x-data="{ abierto: false }" class="sticky top-0 z-50 border-b border-blue-navy/10 bg-white/95 backdrop-blur-md">
        <div class="portal-header-container mx-auto flex h-[4.75rem] w-full items-center justify-between">
            <a data-editor-fixed href="{{ route('home') }}" class="group flex min-w-0 items-center gap-3 !text-blue-navy" aria-label="{{ $navegacion('inicio_accesible') }}">
                <img data-editorial-foto="logo" src="{{ \App\Support\FotosEditoriales::url('logo') }}" alt="{{ \App\Support\FotosEditoriales::alt('logo', '') }}" class="h-12 w-auto shrink-0 object-contain" />
                <span class="h-10 w-px shrink-0 bg-blue-navy/20" aria-hidden="true"></span>
                <span class="min-w-0 leading-tight">
                    <span data-portal-copy="navegacion.institucion" class="hidden text-[0.68rem] font-semibold uppercase tracking-[0.12em] text-text-secondary sm:block">{{ $navegacion('institucion') }}</span>
                    <span data-portal-copy="navegacion.laboratorio" class="block truncate font-display text-base font-bold text-blue-navy sm:text-lg">{{ $navegacion('laboratorio') }}</span>
                </span>
            </a>

            <nav class="hidden h-full min-w-0 items-center gap-0 lg:flex" aria-label="{{ $navegacion('principal') }}">
                <a href="{{ route('home') }}" class="inline-flex h-full items-center border-b-2 px-2 text-[clamp(.78rem,1vw,.9rem)] font-semibold transition {{ request()->routeIs('home') ? 'border-science-blue !text-blue-navy' : 'border-transparent !text-text-secondary hover:!text-blue-navy' }}">{{ $navegacion('inicio') }}</a>
                <a href="{{ route('laboratorio') }}" class="inline-flex h-full items-center border-b-2 px-2 text-[clamp(.78rem,1vw,.9rem)] font-semibold transition {{ request()->routeIs('laboratorio') ? 'border-science-blue !text-blue-navy' : 'border-transparent !text-text-secondary hover:!text-blue-navy' }}">{{ $navegacion('el_laboratorio') }}</a>
                <a wire:navigate.hover href="{{ route('portal.catalogo', ['vista' => 'mapa']) }}" @if(request()->routeIs('portal.catalogo')) aria-current="page" @endif class="inline-flex h-full items-center border-b-2 px-2 text-[clamp(.78rem,1vw,.9rem)] font-semibold transition {{ request()->routeIs('portal.catalogo') ? 'border-science-blue !text-blue-navy' : 'border-transparent !text-text-secondary hover:!text-blue-navy' }}">{{ $navegacion('explorar_coleccion') }}</a>
                <a href="{{ route('depositos.portal') }}" class="inline-flex h-full items-center border-b-2 px-2 text-[clamp(.78rem,1vw,.9rem)] font-semibold transition {{ request()->routeIs('depositos.*') ? 'border-science-blue !text-blue-navy' : 'border-transparent !text-text-secondary hover:!text-blue-navy' }}">{{ $navegacion('depositos') }}</a>
            </nav>

            @if(\App\Support\AccesoCatalogo::completo())
                <div data-editor-fixed class="flex shrink-0 items-center gap-3">
                    <div data-editor-no-text class="hidden max-w-56 min-w-0 text-right text-xs sm:block">
                        <strong class="block truncate">Hola, {{ auth()->user()->nombreSaludo() }}</strong>
                        <div class="flex items-center justify-end gap-2">
                            @if(auth()->user()->rolesAsignados()->count() > 1)
                                <details class="relative" x-data x-on:keydown.escape.stop="$el.open = false" x-on:click.outside="$el.open = false"><summary class="cursor-pointer">Cambiar perfil</summary><div class="absolute right-0 z-50 w-64 rounded-lg border border-border bg-surface p-3 text-left shadow-lg"><livewire:selector-rol-activo /></div></details>
                            @endif
                            <x-portal-logout class="portal-logout-compact" />
                        </div>
                    </div>
                    @if(\App\Support\BotonesSistema::visible('panel.curador'))
                    <a @if(\App\Support\BotonesSistema::permitido('panel.curador')) href="{{ route('dashboard') }}" @else aria-disabled="true" tabindex="-1" @endif class="portal-curator-access" aria-label="Ir al panel del curador">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3h7v7H3zm11 0h7v7h-7zM3 14h7v7H3zm11 0h7v7h-7z"/></svg>
                    <span data-portal-copy="navegacion.panel_curador" class="portal-curator-full-label">{{ $navegacion('panel_curador') }}</span>
                    <span data-portal-copy="navegacion.panel_corto" class="portal-curator-short-label" aria-hidden="true">{{ $navegacion('panel_corto') }}</span>
                    </a>
                    @endif
                </div>
            @else
            <div class="hidden shrink-0 items-center gap-3 lg:flex">
                <x-pwa-install-button />
                @auth
                    <a href="{{ route('dashboard') }}" wire:navigate class="inline-flex min-h-11 items-center gap-2 rounded-md border border-blue-navy px-4 py-2 text-sm font-semibold !text-blue-navy transition hover:bg-blue-navy/[0.04] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-science-blue">
                        <svg viewBox="0 0 24 24" aria-hidden="true" class="size-4 fill-none stroke-current stroke-2"><circle cx="12" cy="8" r="4" /><path d="M4 21a8 8 0 0 1 16 0" /></svg>
                        {{ $navegacion('cuenta') }}
                    </a>
                    <x-portal-logout />
                @else
                    <div class="flex items-center gap-2">
                        <a href="{{ route('login') }}" wire:navigate class="inline-flex min-h-11 items-center gap-2 rounded-md border border-blue-navy px-4 py-2 text-sm font-semibold !text-blue-navy transition hover:bg-blue-navy/[0.04] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-science-blue">
                            <svg viewBox="0 0 24 24" aria-hidden="true" class="size-4 fill-none stroke-current stroke-2"><circle cx="12" cy="8" r="4" /><path d="M4 21a8 8 0 0 1 16 0" /></svg>
                            {{ $navegacion('iniciar_sesion') }}
                        </a>
                        <a href="{{ route('register') }}" wire:navigate class="inline-flex min-h-11 items-center gap-2 rounded-md bg-blue-navy px-4 py-2 text-sm font-semibold !text-white transition hover:bg-[#244872] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-science-blue focus-visible:ring-offset-2">
                            {{ $navegacion('crear_cuenta') }}
                        </a>
                    </div>
                @endauth
            </div>
            @endif

            <div class="portal-mobile-actions lg:hidden">
            @if($mostrarChat)
            <button id="portal-chat-mobile-trigger" type="button" class="portal-mobile-chat-button"
                x-data="{ chatAbierto: false }" x-on:portal-chat-state.window="chatAbierto = $event.detail.abierto"
                x-on:click="abierto = false; $dispatch('portal-chat-toggle')"
                aria-label="Abrir asistente HubDigital" aria-controls="chat-bot-panel" :aria-expanded="chatAbierto.toString()">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16v12H9l-5 4V4Z" /></svg>
            </button>
            @endif
            <button
                x-ref="menuButton"
                type="button"
                @click="abierto = !abierto"
                :aria-expanded="abierto.toString()"
                aria-controls="menu-portal-movil"
                class="inline-flex size-11 shrink-0 items-center justify-center rounded-md border border-blue-navy/20 text-blue-navy transition hover:bg-blue-navy/[0.04] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-science-blue lg:hidden"
            >
                <span class="sr-only" x-text="abierto ? @js($navegacion('cerrar_menu')) : @js($navegacion('abrir_menu'))">{{ $navegacion('abrir_menu') }}</span>
                <svg x-show="!abierto" viewBox="0 0 24 24" aria-hidden="true" class="size-6 fill-none stroke-current stroke-2"><path d="M4 7h16M4 12h16M4 17h16" stroke-linecap="round" /></svg>
                <svg x-cloak x-show="abierto" viewBox="0 0 24 24" aria-hidden="true" class="size-6 fill-none stroke-current stroke-2"><path d="m6 6 12 12M18 6 6 18" stroke-linecap="round" /></svg>
            </button>
            </div>
        </div>

        <nav
            id="menu-portal-movil"
            x-cloak
            x-show="abierto"
            x-transition.opacity.duration.150ms
            @click.outside="abierto = false"
            @keydown.escape.window="if (abierto) { abierto = false; $nextTick(() => $refs.menuButton.focus()) }"
            class="border-t border-blue-navy/10 bg-white px-5 py-4 shadow-lg lg:hidden"
            aria-label="{{ $navegacion('principal_movil') }}"
        >
            <div class="portal-container mx-auto grid gap-1">
                <a href="{{ route('home') }}" @click="abierto = false" class="flex min-h-11 items-center border-l-2 border-transparent px-3 text-sm font-semibold !text-blue-navy hover:border-science-blue hover:bg-[#F5F8FC]">{{ $navegacion('inicio') }}</a>
                <a href="{{ route('laboratorio') }}" @click="abierto = false" class="flex min-h-11 items-center border-l-2 px-3 text-sm font-semibold {{ request()->routeIs('laboratorio') ? 'border-science-blue !text-blue-navy' : 'border-transparent !text-blue-navy hover:bg-[#F5F8FC]' }}">{{ $navegacion('el_laboratorio') }}</a>
                <a wire:navigate.hover href="{{ route('portal.catalogo', ['vista' => 'mapa']) }}" @click="abierto = false" class="flex min-h-11 items-center border-l-2 border-transparent px-3 text-sm font-semibold !text-blue-navy hover:border-science-blue hover:bg-[#F5F8FC]">{{ $navegacion('explorar_coleccion') }}</a>
                <a href="{{ route('depositos.portal') }}" @click="abierto = false" class="flex min-h-11 items-center border-l-2 border-transparent px-3 text-sm font-semibold !text-blue-navy hover:border-science-blue hover:bg-[#F5F8FC]">{{ $navegacion('depositos') }}</a>
                <x-pwa-install-button />
                @auth
                    @if(auth()->user()->hasVerifiedEmail() && !auth()->user()->must_change_password && auth()->user()->rolesAsignados()->count() > 1)
                        <details class="my-2 rounded-md border border-blue-navy/20 p-3" x-data x-on:keydown.escape.stop="$el.open = false">
                            <summary class="min-h-11 cursor-pointer py-3 text-sm font-semibold text-blue-navy">Cambiar perfil</summary>
                            <div class="pt-2"><livewire:selector-rol-activo /></div>
                        </details>
                    @endif
                    <a href="{{ route('dashboard') }}" wire:navigate class="mt-2 flex min-h-11 items-center justify-center rounded-md bg-blue-navy px-4 text-sm font-semibold !text-white">{{ $navegacion('cuenta') }}</a>
                    <x-portal-logout class="w-full" />
                @else
                    <a href="{{ route('register') }}" wire:navigate class="mt-2 flex min-h-11 items-center justify-center rounded-md bg-blue-navy px-4 text-sm font-semibold !text-white">{{ $navegacion('crear_cuenta') }}</a>
                    <a href="{{ route('login') }}" wire:navigate class="flex min-h-11 items-center justify-center rounded-md border border-blue-navy/25 px-4 text-sm font-semibold !text-blue-navy">{{ $navegacion('tengo_cuenta') }}</a>
                @endauth
            </div>
        </nav>
    </header>

    @if(request()->routeIs('home'))
        <div class="portal-container mx-auto flex w-full justify-end px-3">
            <x-pwa-install-button />
            <x-pwa-guia-iphone />
        </div>
    @endif

    @if(auth()->user()?->hasVerifiedEmail() && !auth()->user()->must_change_password)
        <x-pwa-inicio :portal="true" />
    @endif

    @php($accesosPantalla = app(\App\Support\PermisosPantalla::class)->contexto())
    <main id="contenido-principal" class="flex-1" data-accesos-pantalla="{{ $accesosPantalla['ruta'] }}" data-accesos-modos="{{ $accesosPantalla['modos'] }}">
        {{ $slot }}
    </main>

    @unless(request()->routeIs('laboratorio', 'portal.catalogo', 'portal.estadisticas', 'prestamos.curador.matriz.columnas'))
    <footer class="border-t-4 border-bio-green bg-[#102B4E] text-white/75">
        @php($versionPortal = app(\App\Support\InformacionRelease::class)->obtener())
        <div class="portal-container mx-auto grid gap-10 py-12 lg:grid-cols-[1.15fr_0.7fr_0.9fr]">
            <div>
                <div class="flex items-center gap-3">
                    <img data-editorial-foto="logo" src="{{ \App\Support\FotosEditoriales::url('logo') }}" alt="{{ \App\Support\FotosEditoriales::alt('logo', $navegacion('logo_alt')) }}" class="h-14 w-auto object-contain" />
                    <div class="border-l border-white/20 pl-3">
                        <p class="font-display text-lg font-semibold text-white">{{ $navegacion('laboratorio') }}</p>
                        <p class="mt-1 text-xs uppercase tracking-[0.12em] text-white/60">{{ $navegacion('institucion') }}</p>
                    </div>
                </div>
                <p class="mt-5 max-w-md text-sm leading-6">{{ $navegacion('pie_descripcion') }}</p>
            </div>

            <div>
                <h2 class="text-xs font-semibold uppercase tracking-[0.14em] text-white">{{ $navegacion('enlaces') }}</h2>
                <ul class="mt-4 space-y-2 text-sm">
                    <li><a href="{{ route('home') }}" class="!text-white/75 hover:!text-white">{{ $navegacion('inicio') }}</a></li>
                    <li><a wire:navigate.hover href="{{ route('portal.catalogo', ['vista' => 'mapa']) }}" class="!text-white/75 hover:!text-white">{{ $navegacion('coleccion') }}</a></li>
                    <li><a href="{{ route('depositos.portal') }}" class="!text-white/75 hover:!text-white">{{ $navegacion('depositos') }}</a></li>
                    <li><a href="{{ route('portal.version') }}" class="!text-white/75 hover:!text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white" aria-label="{{ $navegacion('version_ayuda') }}">
                        {{ $navegacion('version') }}
                        @if($versionPortal['disponible'])
                            · {{ $versionPortal['version'] }}
                        @endif
                    </a></li>
                </ul>
            </div>

            <div>
                <h2 class="text-xs font-semibold uppercase tracking-[0.14em] text-white">{{ $navegacion('ubicacion') }}</h2>
                <p class="mt-4 text-sm leading-6">{{ \App\Support\PortalCopy::text('contacto.direccion') }}</p>
                <a href="mailto:{{ \App\Support\PortalCopy::text('contacto.email') }}" class="mt-3 inline-flex text-sm !text-white/75 hover:!text-white">{{ \App\Support\PortalCopy::text('contacto.email') }}</a>
            </div>
        </div>
        <div class="border-t border-white/10">
            <div class="portal-container mx-auto flex flex-col gap-2 py-5 text-xs text-white/55 md:flex-row md:items-center md:justify-between">
                <p>Escuela Politécnica Nacional · Laboratorio de Invertebrados</p>
                <p>{{ $navegacion('divulgacion') }}</p>
            </div>
        </div>
    </footer>
    @endunless

    @if(!$vistaEditorial || request()->routeIs('home'))
        <x-platform-footer />
    @endif

    @if($mostrarChat)
        @livewire(\Modules\CatalogoPublico\Presentation\Http\Controllers\ChatBotWidget::class, ['puedeOcultar' => request()->routeIs('portal.catalogo')])
    @endif

    {{-- Descargar desde la cabecera sin bloquear el contenido. La sesión queda vigente antes de Livewire. --}}
    @if(request()->routeIs('portal.catalogo'))<script src="{{ route('portal.pwa-arranque') }}"></script>@endif
    @fluxScripts
</body>
</html>
