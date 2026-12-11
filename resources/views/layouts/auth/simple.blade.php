<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    @php($entradaMovil = request()->routeIs('login'))
    <head>
        @include('partials.head', ['espacioTrabajoMovil' => $entradaMovil])
        @if($entradaMovil)
            <link rel="stylesheet" href="{{ asset('css/sistema-movil.css') }}?v={{ filemtime(public_path('css/sistema-movil.css')) }}" />
        @endif
    </head>
    <body @class(['min-h-screen bg-bg-main antialiased', 'hub-acceso-movil' => $entradaMovil])>
        <x-estado-conectividad />
        {{-- Subtle background radial touches --}}
        <div class="hub-auth-bg pointer-events-none fixed inset-0 overflow-hidden" aria-hidden="true"></div>

        <div class="hub-acceso-contenedor relative flex min-h-svh flex-col items-center justify-start overflow-x-hidden px-3 py-3 sm:px-5 sm:py-5 md:px-8">
            <div class="flex w-full max-w-2xl flex-col gap-3 sm:gap-4">

                <a href="{{ route('home') }}" class="hub-acceso-logo-escritorio flex items-center justify-center" wire:navigate>
                    <img src="{{ \App\Support\FotosEditoriales::url(\App\Support\FotosEditoriales::ACCESO_SISTEMA) }}"
                         alt="{{ \App\Support\FotosEditoriales::alt(\App\Support\FotosEditoriales::ACCESO_SISTEMA, \App\Support\FotosEditoriales::ALT_SISTEMA) }}"
                         class="h-10 w-auto max-w-full object-contain sm:h-12" data-logo-acceso />
                </a>
                @if($entradaMovil)
                    <div class="hub-acceso-marca">
                        <x-app-logo-icon class="hub-marca-app__icono" />
                        <span>HubDigital</span>
                    </div>
                @endif

                {{-- Card --}}
                <div class="hub-acceso-caja min-w-0 rounded-lg border border-border bg-surface px-4 py-4 shadow-sm sm:px-5 sm:py-5">
                    {{ $slot }}
                </div>
                @if($entradaMovil)
                    <a class="hub-acceso-portal" href="{{ route('home', ['portal' => 1]) }}">Volver al portal</a>
                @endif

            </div>
        </div>

        @fluxScripts
    </body>
</html>
