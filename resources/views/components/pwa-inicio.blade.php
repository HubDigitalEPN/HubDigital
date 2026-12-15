@props(['portal' => false])

<aside x-data="hubInicioPwa(@js(['cuenta' => hash('sha256', (string) auth()->id()), 'sesion' => hash('sha256', session()->getId())]))" x-cloak x-show="oferta"
    x-on:hub-pwa-status.window="if (!ocupada && $event.detail.status === 'enabled') consultar($event.detail)"
    aria-label="Avisos de HubDigital" data-hub-pwa-inicio
    @class(['fixed inset-x-3 z-[55] mx-auto max-w-sm rounded-2xl border border-border bg-surface p-3 text-text-primary shadow-lg',
        'bottom-[calc(env(safe-area-inset-bottom,0px)_+_12px)]' => $portal,
        'bottom-[calc(var(--hub-movil-navegacion,0px)_+_env(safe-area-inset-bottom,0px)_+_12px)]' => ! $portal])>
    <div class="flex items-center gap-2">
        <flux:icon name="bell" class="size-5 shrink-0 text-science-blue" />
        <h2 class="text-sm font-semibold" x-text="oferta === 'instalar' ? 'Recibe avisos en el iPhone' : 'Recibe avisos de HubDigital'"></h2>
    </div>
    <div class="mt-2 flex flex-wrap items-center gap-x-2">
        <button x-show="oferta === 'avisos' && estado !== 'denied'" type="button"
            class="min-h-11 rounded-lg bg-science-blue px-3 text-sm font-semibold text-white disabled:opacity-60"
            x-bind:disabled="ocupada" x-bind:aria-busy="ocupada" x-on:click="activar()"
            x-text="ocupada ? 'Activando…' : 'Activar avisos'"></button>
        <div x-show="oferta === 'instalar'"><x-pwa-guia-iphone /></div>
        <button type="button" class="min-h-11 rounded-lg px-3 text-sm font-semibold" x-bind:disabled="ocupada"
            x-on:click="omitir()">Ahora no</button>
    </div>
    <p x-show="mensaje" x-text="mensaje" role="status" class="mt-1 text-xs text-text-secondary"></p>
</aside>
