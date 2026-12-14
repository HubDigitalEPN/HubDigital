<div class="hub-transactional-ui hub-depositos-ui hub-workspace hub-recepcion p-4 sm:p-6 space-y-4" x-data="{ lotesAbiertos: false }">
    <div>
        <flux:heading size="xl" level="1" class="font-display">
            <span class="hub-recepcion-titulo-escritorio">Recepción física de lotes</span>
            <span class="hub-recepcion-titulo-movil">Recepción física</span>
        </flux:heading>
        <x-gestionprestamosrecepciones::pasos-recepcion-movil :paso="1" />
    </div>

    <section class="hub-recepcion-captura rounded-xl border border-border bg-surface p-4 shadow-sm" x-data="hubEscanerIngreso">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div class="hub-recepcion-cabecera">
                <h2 class="font-display text-lg font-semibold text-blue-navy">Ingreso de ventanilla</h2>

            </div>
            <form wire:submit="abrirPorCodigo" class="hub-recepcion-form grid w-full gap-2 sm:grid-cols-[minmax(0,1fr)_auto_auto] lg:w-[36rem]" x-data="{ manualAbierto: @js($errors->has('codigoQr')) }">
                <flux:button class="hub-recepcion-escanear" type="button" icon="camera" x-on:click="iniciar" x-bind:disabled="activo">Escanear QR</flux:button>
                <button type="button" class="hub-recepcion-alternativa" aria-controls="recepcion-codigo-manual"
                    x-bind:aria-expanded="manualAbierto" x-on:click="manualAbierto = !manualAbierto">
                    <flux:icon name="pencil-square" class="size-4" /> Ingresar código
                </button>
                <div id="recepcion-codigo-manual" class="hub-recepcion-manual" x-bind:data-abierto="manualAbierto ? 'true' : 'false'" data-abierto="{{ $errors->has('codigoQr') ? 'true' : 'false' }}">
                    <label for="codigo-qr-recepcion" class="hub-recepcion-etiqueta">Código QR del lote</label>
                    <flux:input id="codigo-qr-recepcion" class="hub-recepcion-codigo" wire:model="codigoQr" icon="qr-code" placeholder="LOTE-ABC123"
                        aria-label="Código QR del lote" autocomplete="off" autocapitalize="characters" spellcheck="false" />
                    <flux:button class="hub-recepcion-abrir" type="submit" variant="primary" icon="arrow-right">Abrir</flux:button>
                </div>
            </form>
        </div>
        <div x-show="activo" x-cloak class="hub-recepcion-camara mt-4 space-y-3">
            <video x-ref="camara" autoplay muted playsinline aria-label="Cámara para escanear el QR" class="mx-auto max-h-72 w-full rounded-lg bg-slate-900 object-contain"></video>
            <flux:button type="button" x-on:click="cerrar">Cerrar cámara</flux:button>
        </div>
        <p x-show="mensaje" x-text="mensaje" class="mt-2 text-sm text-text-secondary" role="status" x-cloak></p>
        <flux:error name="codigoQr" class="mt-2" />
    </section>

    <button type="button" class="hub-recepcion-alternativa" aria-controls="recepcion-listado" x-bind:aria-expanded="lotesAbiertos" x-on:click="lotesAbiertos = !lotesAbiertos">
        <flux:icon name="queue-list" class="size-4" /> Ver lotes
    </button>
    <div id="recepcion-listado" class="hub-recepcion-listado" x-bind:data-abierto="lotesAbiertos ? 'true' : 'false'" data-abierto="false">
    <section class="hub-recepcion-filtros grid gap-2 rounded-lg border border-border bg-surface p-2 shadow-sm lg:grid-cols-[auto_minmax(18rem,1fr)] lg:items-center" aria-label="Filtros de recepciones">
    <div class="hub-recepcion-estados inline-flex max-w-full overflow-x-auto p-1" role="group" aria-label="Estado de recepciones">
        @foreach (['pendientes' => 'Por recibir', 'verificacion' => 'Validar contenido', 'historial' => 'Historial'] as $valor => $etiqueta)
            <button type="button" wire:click="cambiarVista('{{ $valor }}')" aria-pressed="{{ $vista === $valor ? 'true' : 'false' }}"
                @class([
                    'inline-flex shrink-0 items-center gap-2 rounded-md px-3 py-2 text-sm font-medium transition-colors',
                    'bg-blue-navy text-white' => $vista === $valor,
                    'text-text-secondary hover:text-text-primary' => $vista !== $valor,
                ])>
                {{ $etiqueta }}
                <span @class([
                    'inline-flex min-w-5 items-center justify-center rounded-full px-1.5 py-0.5 text-xs tabular-nums',
                    'bg-white/20 text-white' => $vista === $valor,
                    'bg-bg-main text-text-secondary' => $vista !== $valor,
                ])>{{ $contadores[$valor] }}</span>
            </button>
        @endforeach
    </div>

    <flux:input class="hub-recepcion-busqueda" wire:model.live.debounce.300ms="busqueda" icon="magnifying-glass" placeholder="Buscar lotes" aria-label="Buscar lotes" />
    </section>

    <div class="grid gap-3">
        @forelse($solicitudes as $solicitud)
            @php $recepcion = $recepciones->get($solicitud->id); @endphp
            <div class="hub-recepcion-lote rounded-xl border border-border bg-surface p-4 shadow-sm sm:flex sm:items-center sm:justify-between sm:gap-4">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-xs text-text-secondary">{{ $solicitud->numero }}</span>
                        <flux:badge size="sm" color="sky">{{ $solicitud->tipo_tramite }}</flux:badge>
                        @if($solicitud->entrega_programada_para)
                            <flux:badge size="sm" color="indigo" icon="calendar-days">{{ $solicitud->flujoIngreso()->etiquetaEntrega() }}</flux:badge>
                        @endif
                        @if($solicitud->recepcion_qr_en)
                            <x-gestionprestamosrecepciones::deposito-status-badge :estado="$solicitud->estadoPresentacion()" />
                        @elseif($recepcion)
                            <x-gestionprestamosrecepciones::recepcion-status-badge :estado="$recepcion->estado" />
                        @else
                            <flux:badge size="sm" color="amber">Pendiente de constatar</flux:badge>
                        @endif
                    </div>
                    <p class="mt-2 font-medium text-text-primary">{{ $nombres[$solicitud->investigador_id] ?? $solicitud->nombre_investigador_documento }}</p>
                    <p class="mt-1 text-xs text-text-secondary">Lote {{ $solicitud->codigo_qr }} · {{ $solicitud->grupo_animal ?? 'Grupo por confirmar' }}@if($solicitud->entrega_programada_para) · Prevista: @fechaEc($solicitud->entrega_programada_para, 'd/m H:i')@endif</p>
                </div>
                <flux:button class="hub-recepcion-lote-accion mt-3 w-full sm:mt-0 sm:w-auto" variant="primary" icon="clipboard-document-check" wire:navigate
                    href="{{ $solicitud->recepcion_qr_en && ! $solicitud->flujoIngreso()->puedeRecibirNuevaEntrega() ? route('depositos.ingreso.contenido', $solicitud->id) : route('prestamos.lote.resolver', $solicitud->codigo_qr) }}">
                    {{ $solicitud->flujoIngreso()->puedeRecibirNuevaEntrega() ? 'Abrir nueva entrega' : ($solicitud->contenido_validado_en ? 'Recibida y validada' : ($solicitud->recepcion_qr_en ? 'Registrar y validar contenido' : ($recepcion ? 'Ver recepción' : 'Validar ingreso'))) }}
                </flux:button>
            </div>
        @empty
            <div class="hub-compact-empty rounded-lg border border-border bg-surface text-sm text-text-secondary shadow-sm">
                <flux:icon name="inbox" class="size-6 text-text-secondary/50" />
                <span>No hay lotes en esta bandeja.</span>
            </div>
        @endforelse
    </div>
    </div>
</div>
