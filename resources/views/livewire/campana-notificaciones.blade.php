<div wire:poll.30s
    x-data="{
        open: false,
        enMovil: false,
        pwaStatus: 'checking',
        pwaMessage: '',
        coords: { left: 0, top: 0 },
        toggle() {
            if (this.open) return this.$refs.panel.close();
            this.enMovil = this.usarHojaMovil();
            if (this.enMovil) {
                this.$refs.panel.showModal();
            } else {
                this.$refs.panel.show();
                this.reposition();
            }
            this.open = true;
        },
        usarHojaMovil() {
            return document.body.classList.contains('hub-sistema') && matchMedia('(max-width: 767px)').matches;
        },
        ajustarPanel() {
            if (!this.open) return;
            if (this.enMovil !== this.usarHojaMovil()) this.$refs.panel.close();
            else if (!this.enMovil) this.reposition();
        },
        reposition() {
            const t = this.$refs.trigger.getBoundingClientRect();
            const margin = 8;
            const vw = window.innerWidth;
            const pw = (this.$refs.panel && this.$refs.panel.offsetWidth) || 320;
            let left = t.left;
            if (left + pw > vw - margin) left = vw - pw - margin;
            if (left < margin) left = margin;
            this.coords = { left, top: t.bottom + margin };
        },
    }"
    x-on:resize.window="ajustarPanel()"
    x-on:scroll.window.capture="open && !enMovil && reposition()"
    x-on:keydown.escape.window="if (open && !enMovil) $refs.panel.close()"
    x-on:hub-pwa-status.window="pwaStatus = $event.detail.status; pwaMessage = $event.detail.message || ''"
    class="relative"
    data-hub-notification-root>

    {{-- Cada identidad pendiente se observa por separado. El atributo no vive
         en el contenedor Livewire porque puede cambiar sin que el nodo cambie. --}}
    <div class="sr-only" aria-hidden="true">
        @foreach($notificacionesPendientes as $pendiente)
            <span
                wire:key="aviso-pwa-{{ $pendiente->id }}"
                data-hub-notification-id="{{ $pendiente->data['eventoId'] ?? $pendiente->id }}"
                data-hub-notification-record-id="{{ $pendiente->id }}"
                data-hub-notification-title="HubDigital · Laboratorio de Invertebrados"
                data-hub-notification-body="{{ $pendiente->data['mensaje'] ?? '' }}"
                data-hub-notification-url="{{ $pendiente->data['url'] ?? '' }}"
                data-hub-notification-action="{{ $pendiente->data['accion'] ?? 'Abrir expediente' }}"
            ></span>
        @endforeach
    </div>

    <button type="button" x-ref="trigger" x-on:click="toggle()" aria-haspopup="dialog" aria-controls="hub-avisos-panel" x-bind:aria-expanded="open"
        class="inline-flex items-center justify-center size-9 rounded-lg text-current transition-colors hover:bg-white/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/70" aria-label="Notificaciones">
        <span class="relative inline-flex">
            <flux:icon name="bell" class="size-5" />
            @if($noLeidas > 0)
                <span class="pointer-events-none absolute -top-2 -right-2 inline-flex items-center justify-center min-w-[1rem] h-4 px-1 rounded-full bg-error text-white text-[10px] leading-none font-bold tabular-nums ring-2 ring-surface">
                    {{ $noLeidas > 9 ? '9+' : $noLeidas }}
                </span>
            @endif
        </span>
    </button>

    <dialog id="hub-avisos-panel" aria-labelledby="hub-avisos-titulo" x-ref="panel" wire:ignore.self
        x-on:close="open = false"
        x-on:click.self="if (enMovil) $el.close()"
        x-on:click.outside="if (open && !enMovil && !$refs.trigger.contains($event.target)) $el.close()"
        :style="enMovil ? '' : `left: ${coords.left}px; top: ${coords.top}px`"
        class="hub-avisos-panel hub-hoja-movil fixed z-50 m-0 w-80 max-w-[calc(100dvi-1rem)] overflow-hidden rounded-xl border border-border bg-surface p-0 shadow-[0_18px_42px_rgba(16,43,70,.18)]">

        <div class="hub-hoja-movil__cabecera flex items-center justify-between gap-3 border-b border-border px-4 py-3">
            <h2 id="hub-avisos-titulo" class="font-display text-base font-semibold text-blue-navy">Notificaciones</h2>
            @if($noLeidas > 0)
                <button type="button" wire:click="marcarTodasLeidas" class="hub-avisos-enlace shrink-0 text-end text-xs font-medium text-science-blue hover:underline">
                    Marcar como leídas
                </button>
            @endif
        </div>

        <div class="hub-avisos-permiso border-b border-border bg-bg-main px-4 py-2.5" data-hub-notification-opt-in>
            <button type="button" x-show="!['enabled', 'install-required', 'unsupported'].includes(pwaStatus)" x-on:click="window.hubPwaNotifications?.enable()"
                class="hub-avisos-enlace flex w-full items-center justify-center gap-1.5 text-xs font-semibold text-science-blue hover:underline">
                <flux:icon name="device-phone-mobile" class="size-3.5" />
                Activar avisos del dispositivo
            </button>
            <button type="button" x-show="pwaStatus === 'enabled'" x-on:click="window.hubPwaNotifications?.disable()"
                class="hub-avisos-enlace flex w-full items-center justify-center gap-1.5 text-xs font-semibold text-bio-green hover:underline">
                <flux:icon name="check-circle" class="size-3.5" />
                Avisos activos · Desactivar
            </button>
            <p class="mt-1 text-xs text-text-secondary" role="status" x-show="pwaMessage && pwaStatus !== 'enabled'" x-text="pwaMessage"></p>
        </div>

        <div class="hub-hoja-movil__contenido hub-avisos-lista max-h-96 overflow-y-auto divide-y divide-border">
            @forelse($notificaciones as $n)
                @php $leida = $n->read_at !== null; @endphp
                <button type="button" wire:click="abrir('{{ $n->id }}')" x-on:click="if (enMovil) $refs.panel.close()"
                    class="hub-avisos-fila flex w-full items-start gap-3 px-4 py-3 text-left hover:bg-bg-main transition-colors {{ $leida ? '' : 'bg-science-blue/5' }}" @unless($leida) data-no-leida @endunless>
                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-bg-main border border-border">
                        <flux:icon name="{{ $n->data['icono'] ?? 'bell' }}" class="size-4 text-science-blue" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm text-text-primary leading-snug">{{ $n->data['mensaje'] ?? 'Notificación' }}</p>
                        <p class="text-xs text-text-secondary mt-0.5">{{ $n->created_at->diffForHumans() }}</p>
                    </div>
                    @unless($leida)
                        <span class="mt-1 size-2 shrink-0 rounded-full bg-science-blue"></span>
                    @endunless
                </button>
            @empty
                <div class="px-4 py-10 text-center">
                    <flux:icon name="bell-slash" class="size-7 mx-auto text-text-secondary/40" />
                    <p class="text-sm text-text-secondary mt-2">Sin notificaciones</p>
                </div>
            @endforelse
        </div>

        <div @class(['hub-hoja-movil__pie hub-avisos-pie', 'border-t border-border px-4 py-2.5' => $notificaciones->isNotEmpty()])>
            @if($notificaciones->isNotEmpty())
                @if($puedeCargarMasHistorial)
                    <button type="button" wire:click="cargarMasHistorial" class="hub-avisos-enlace mb-2 flex w-full items-center justify-center text-xs font-medium text-science-blue hover:underline">
                        Ver notificaciones anteriores
                    </button>
                @endif
                <button type="button" wire:click="eliminarTodas"
                    wire:confirm="¿Vaciar todas las notificaciones? Esta acción no se puede deshacer."
                    class="hub-avisos-vaciar flex w-full items-center justify-center gap-1.5 text-xs font-medium text-error hover:underline">
                    <flux:icon name="trash" class="size-3.5" />
                    Vaciar notificaciones
                </button>
            @endif
            <button class="hub-hoja-movil__cerrar hub-avisos-cerrar" type="button" x-on:click="$refs.panel.close()" aria-label="Cerrar notificaciones">Cerrar</button>
        </div>
    </dialog>
</div>
