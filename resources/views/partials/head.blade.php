<meta charset="utf-8" />
<meta name="hub-public-shell" content="2">
<script id="hub-pwa-install-bootstrap" data-navigate-once>
    // Conservar el evento nativo antes de cargar Vite, Alpine o Livewire.
    window.hubPwaInstallState ??= {pendiente: null, instalada: false, escuchando: false, enProceso: false};
    if (!window.hubPwaInstallState.escuchando) {
        window.hubPwaInstallState.escuchando = true;
        window.addEventListener('beforeinstallprompt', evento => {
            evento.preventDefault();
            window.hubPwaInstallState.pendiente = evento;
            window.dispatchEvent(new Event('hub-pwa-install-state'));
        });
        window.addEventListener('appinstalled', () => {
            window.hubPwaInstallState.instalada = true;
            window.hubPwaInstallState.pendiente = null;
            window.dispatchEvent(new Event('hub-pwa-installed'));
            window.dispatchEvent(new Event('hub-pwa-install-state'));
        });
    }
</script>
<script id="textos-sistema-datos" type="application/json">{!! json_encode(\App\Support\TextosSistema::diccionario(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
<script id="textos-editoriales-datos" type="application/json">{!! json_encode(\App\Support\EditorPortal::diccionario(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
<script id="disposicion-contenido-datos" type="application/json">{!! json_encode(\App\Support\DisposicionContenido::publicadas(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@php($paginaDisposicion = array_search(request()->route()?->getName(), \App\Support\EditorPortal::paginas(), true))
<script>document.documentElement.dataset.disposicionPortal=@json($paginaDisposicion !== false && $paginaDisposicion !== 'laboratorio' ? $paginaDisposicion : '');</script>
<script src="{{ asset('js/contenido-disposicion.js') }}?v={{ filemtime(public_path('js/contenido-disposicion.js')) }}" defer></script>
<link rel="stylesheet" href="{{ asset('css/contenidos-editor.css') }}?v={{ filemtime(public_path('css/contenidos-editor.css')) }}" />
@if(request()->routeIs('admin.contenidos'))
<link rel="stylesheet" href="{{ asset('css/pagina-laboratorio.css') }}?v={{ filemtime(public_path('css/pagina-laboratorio.css')) }}" />
<script src="{{ asset('js/laboratorio-layout.js') }}?v={{ filemtime(public_path('js/laboratorio-layout.js')) }}" data-navigate-once></script>
<script src="{{ asset('js/portal-editor.js') }}?v={{ filemtime(public_path('js/portal-editor.js')) }}" data-navigate-once></script>
@endif
<script src="{{ asset('js/textos-sistema.js') }}?v={{ filemtime(public_path('js/textos-sistema.js')) }}" defer></script>
<script src="{{ asset('js/mapa-pantalla-completa.js') }}?v={{ filemtime(public_path('js/mapa-pantalla-completa.js')) }}" defer></script>
<style>.hub-map-fullscreen{position:fixed!important;inset:0!important;width:100vw!important;height:100dvh!important;z-index:9999!important;background:white}.leaflet-container:fullscreen{width:100vw!important;height:100dvh!important}</style>
<meta name="viewport" content="width=device-width, initial-scale=1.0{{ ($espacioTrabajoMovil ?? false) ? ', viewport-fit=cover' : '' }}" />
@if(request()->routeIs('home') && request()->query() === [])
    <script>
        // Una instalación anterior puede conservar la portada como URL de inicio.
        if (window.matchMedia('(max-width: 767px)').matches
            && (navigator.standalone === true || window.matchMedia('(display-mode: standalone)').matches)) {
            window.location.replace(@json(route('dashboard', absolute: false)));
        }
    </script>
@endif
@if(request()->routeIs('laboratorio'))<link rel="stylesheet" href="{{ asset('css/pagina-laboratorio.css') }}?v={{ filemtime(public_path('css/pagina-laboratorio.css')) }}" />@endif
@if(request()->routeIs('laboratorio'))<script src="{{ asset('js/laboratorio-layout.js') }}?v={{ filemtime(public_path('js/laboratorio-layout.js')) }}" data-navigate-once></script>@endif
<style>:root { color-scheme: light; } :root.dark { color-scheme: dark; }</style>
<script src="{{ asset('js/hub-appearance.js') }}?v={{ filemtime(public_path('js/hub-appearance.js')) }}" data-navigate-once></script>
<script>
    if ('serviceWorker' in navigator && window.isSecureContext) {
        window.hubPortalWarmHome = @json(request()->routeIs('home') && request()->query() === [] && !auth()->check());
        window.hubPortalPwaRegistration = navigator.serviceWorker.register('/service-worker.js', {scope: '/', updateViaCache: 'none'}).catch(() => null);
    }
</script>
<meta name="catalogo-descargas" content="{{ \App\Support\DescargasCatalogo::permitidas() ? 'true' : 'false' }}" />
<meta name="csrf-token" content="{{ csrf_token() }}" />
@if($portalClaro ?? false)
    <meta name="color-scheme" content="light" />
    <style>:root { color-scheme: only light; }</style>
    <script>document.documentElement.classList.remove('dark');</script>
@endif

<title>
    {{ filled($title ?? null) ? $title.' - '.config('app.name', 'Laravel') : config('app.name', 'Laravel') }}
</title>

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="manifest" href="/manifest.webmanifest">
<meta name="theme-color" content="#17375e">
<meta name="application-name" content="HubDigital EPN">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="HubDigital EPN">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Roboto+Slab:wght@600;700&family=Inter:wght@400;500;600&display=swap" onload="this.onload=null;this.rel='stylesheet'" />
<noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto+Slab:wght@600;700&family=Inter:wght@400;500;600&display=swap" /></noscript>
@if(config('services.turnstile.enabled') && request()->routeIs('login', 'register'))
    <link rel="preconnect" href="https://challenges.cloudflare.com">
    <script src="{{ asset('js/hub-turnstile.js') }}?v={{ filemtime(public_path('js/hub-turnstile.js')) }}"></script>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=hubTurnstileReady" async defer></script>
@endif

<script src="{{ asset('js/interactive-grid.js') }}?v={{ filemtime(public_path('js/interactive-grid.js')) }}" defer></script>
<script src="{{ asset('js/card-scroll.js') }}?v={{ filemtime(public_path('js/card-scroll.js')) }}" defer></script>
{{-- La fábrica debe existir antes de que Alpine inicie el primer documento. --}}
<script src="{{ asset('js/chat-shell.js') }}?v={{ filemtime(public_path('js/chat-shell.js')) }}" data-navigate-once></script>
<link rel="stylesheet" href="{{ asset('css/chat-shell.css') }}?v={{ filemtime(public_path('css/chat-shell.css')) }}" />
@livewireScriptConfig
<script src="{{ asset('js/lov-origen.js') }}?v={{ filemtime(public_path('js/lov-origen.js')) }}" defer></script>
@vite(['resources/css/app.css', 'resources/css/portal.css', 'resources/js/app.js'])

<link rel="stylesheet" href="{{ asset('css/formularios-apex.css') }}?v={{ filemtime(public_path('css/formularios-apex.css')) }}" />
<script src="{{ asset('js/formularios-apex.js') }}?v={{ filemtime(public_path('js/formularios-apex.js')) }}" defer></script>
<link rel="stylesheet" href="{{ asset('css/interactive-grid.css') }}?v={{ filemtime(public_path('css/interactive-grid.css')) }}" />
<link rel="stylesheet" href="{{ asset('css/platform-information.css') }}?v={{ filemtime(public_path('css/platform-information.css')) }}" />
<script src="{{ asset('js/platform-information.js') }}?v={{ filemtime(public_path('js/platform-information.js')) }}" defer></script>
