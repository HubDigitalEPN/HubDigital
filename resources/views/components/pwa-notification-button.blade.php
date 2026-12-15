@props(['permitirDesactivar' => false])
<div class="hub-pwa-opt-in" x-data="window.hubPwaNotifications.control()" x-cloak
    x-on:hub-pwa-status.window="actualizar($event.detail)">
    <button type="button" @class(['hub-pwa-enable' => !$permitirDesactivar, 'hub-avisos-enlace flex w-full items-center justify-center gap-1.5 text-xs font-semibold text-science-blue hover:underline' => $permitirDesactivar])
        x-show="!['enabled', 'install-required', 'unsupported'].includes(estado)"
        :disabled="ocupada || estado === 'checking'" :aria-busy="ocupada" x-on:click="activar()">
        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M9 21h6" fill="none" stroke="currentColor" stroke-width="1.8"/></svg>
        <span x-text="ocupada ? 'Activando avisos…' : estado === 'checking' ? 'Consultando…' : estado === 'denied' ? 'Revisar permiso' : 'Activar avisos del dispositivo'">Activar avisos del dispositivo</span>
    </button>
    @if($permitirDesactivar)
        <button type="button" x-show="estado === 'enabled'" x-on:click="desactivar()" :disabled="ocupada" :aria-busy="ocupada"
            class="hub-avisos-enlace flex w-full items-center justify-center gap-1.5 text-xs font-semibold text-bio-green hover:underline">
            <flux:icon name="check-circle" class="size-4" />
            <span x-text="ocupada ? 'Desactivando…' : 'Avisos activos · Desactivar'">Avisos activos · Desactivar</span>
        </button>
    @endif
    <p x-show="mensaje && (estado !== 'enabled' || !@js($permitirDesactivar))" x-text="mensaje" role="status" :class="{ 'font-semibold text-bio-green': estado === 'enabled' }"></p>
</div>
