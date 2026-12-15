@php
    $flujo = $solicitud->flujoIngreso();
    $registrable = $flujo->puedeRecibir() || $flujo->puedeRecibirNuevaEntrega();
@endphp

<div class="hub-transactional-ui hub-depositos-ui hub-workspace hub-recepcion-flujo mx-auto max-w-3xl space-y-5 p-4 sm:p-6" data-validar-ingreso-qr>
    <header>
        <h1 class="text-2xl font-semibold"><span class="hub-etapa-movil--solo-escritorio">Recepción en ventanilla</span><span class="hub-etapa-movil--solo-telefono">Verificación del lote</span></h1>
        <p class="hub-recepcion-folio text-text-secondary">{{ $solicitud->numero }}<span class="hub-etapa-movil--solo-escritorio"> · {{ $solicitud->codigo_qr }}</span></p>
    </header>
    <section class="hub-etapa-movil hub-qr-resultado" aria-labelledby="hub-recepcion-etapa-titulo">
        <div class="hub-qr-estado" @if(!$registrable) data-aviso @endif>
            <flux:icon :name="$registrable ? 'check-circle' : 'information-circle'" class="size-6" />
            <h2 id="hub-recepcion-etapa-titulo">{{ $registrable ? 'QR verificado' : 'Lote identificado' }}</h2>
        </div>
        <strong class="hub-qr-codigo">{{ $solicitud->codigo_qr }}</strong>
        @unless($registrable)
            <p>{{ $solicitud->recepcion_qr_rechazada_en ? 'Entrega no recibida' : ($solicitud->recepcion_qr_en ? 'Lote ya recibido' : $solicitud->estado) }}</p>
        @endunless
        <p class="hub-qr-proyecto">{{ $solicitud->solicitud_proyecto ?: 'Proyecto no declarado' }}</p>
        <p>{{ $solicitud->grupo_animal ?: $solicitud->solicitud_grupo ?: 'Grupo no declarado' }}</p>
        <dl aria-label="Material declarado">
            @foreach(['Lotes' => $solicitud->nro_lotes, 'Individuos' => $solicitud->nro_individuos, 'Morfoespecies' => $solicitud->nro_morfoespecies, 'Frascos previstos' => $solicitud->entrega_frascos] as $etiqueta => $cantidad)
                <div><dt>{{ $etiqueta }}</dt><dd>{{ $cantidad ?? 'Sin dato' }}</dd></div>
            @endforeach
        </dl>
    </section>
    @if($solicitud->entrega_programada_para)
        <details class="hub-recepcion-detalle" open x-data x-init="$el.open = matchMedia('(min-width: 768px)').matches"
            x-on:resize.window="if (matchMedia('(min-width: 768px)').matches) $el.open = true">
            <summary>{{ $flujo->etiquetaEntrega() }} · @fechaEc($solicitud->entrega_programada_para, 'd/m H:i')</summary>
            <section class="space-y-3 rounded-lg border border-border p-4" aria-labelledby="fecha-entrega">
            <h2 id="fecha-entrega" class="font-semibold">{{ $flujo->etiquetaEntrega() }}</h2>
            <p class="text-sm">@fechaEc($solicitud->entrega_programada_para) · hora de Ecuador</p>
            @if($solicitud->entrega_frascos !== null)<p class="text-sm">Frascos previstos: <strong>{{ $solicitud->entrega_frascos }}</strong></p>@endif
            @if(filled($solicitud->entrega_nota))<p class="break-words text-sm">Nota del depositante: {{ $solicitud->entrega_nota }}</p>@endif
            @if($flujo->puedeCoordinarEntrega() && in_array($solicitud->entrega_estado, [null, 'propuesta'], true))
                <flux:button wire:click="confirmarFecha" variant="primary" wire:loading.attr="disabled">Confirmar fecha</flux:button>
                <details class="hub-recepcion-detalle" open x-data x-init="$el.open = matchMedia('(min-width: 768px)').matches"
                    x-on:resize.window="if (matchMedia('(min-width: 768px)').matches) $el.open = true">
                    <summary>Proponer otra fecha</summary>
                    <form wire:submit="proponerFecha" class="grid items-end gap-3 sm:grid-cols-[1fr_auto]">
                        <flux:input type="datetime-local" wire:model="fechaAlternativa" label="Fecha y hora alternativa" required />
                        <flux:button type="submit" wire:loading.attr="disabled">Proponer otra fecha</flux:button>
                    </form>
                </details>
            @endif
            </section>
        </details>
    @endif
    @if($aviso)
        <p @class(['text-sm', 'hub-etapa-movil--solo-escritorio' => $aviso->estado === 'completado']) role="status">Documento y aviso: {{ str_replace('_', ' ', $aviso->estado) }}. Correo: {{ str_replace('_', ' ', $aviso->correo_estado) }}. Intentos: {{ $aviso->intentos }}/3.</p>
        @if(in_array($aviso->estado, ['fallido', 'revision_necesaria'], true) && auth()->user()->tieneAlgunRol(\App\Enums\RolUsuario::CURADOR))
            <form wire:submit="reintentarAviso" class="space-y-3 rounded-lg border border-border p-4">
                <flux:textarea wire:model="motivoReintento" label="Motivo del reintento del documento o correo" required maxlength="3000" />
                @if($aviso->estado === 'revision_necesaria')
                    <flux:checkbox wire:model="aceptarPosibleDuplicado" label="Verifiqué el correo y acepto que el reenvío podría duplicarlo" />
                @endif
                <flux:button type="submit" wire:loading.attr="disabled">Programar reintento</flux:button>
            </form>
        @endif
    @endif
    <div @class(['hub-recepcion-estado space-y-3', 'hub-etapa-movil--solo-escritorio' => $registrable])>
    @if($solicitud->recepcion_qr_rechazada_en)
        <flux:callout variant="warning" heading="Entrega no recibida">{{ $solicitud->recepcion_qr_motivo }}. Se requiere autorización del Curador para otro intento.</flux:callout>
        @if(auth()->user()->tieneAlgunRol(\App\Enums\RolUsuario::CURADOR) && $solicitud->estado === 'Aprobada Documentalmente')
            <form wire:submit="autorizarNuevoIntento" class="space-y-3">
                <flux:textarea wire:model="motivo" label="Motivo para autorizar otro intento" required maxlength="3000" />
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled">Autorizar nuevo intento</flux:button>
            </form>
        @endif
    @elseif($flujo->cerrado())
        <flux:callout variant="success" heading="Finalizada · acta firmada">Consulta los documentos y el historial del expediente.</flux:callout>
    @elseif($flujo->puedeRecibirNuevaEntrega())
        <flux:callout variant="info" heading="Nueva entrega">Registra el material cuando se presente en ventanilla.</flux:callout>
    @elseif($solicitud->recepcion_qr_en)
        <flux:callout variant="success" :heading="$solicitud->contenido_validado_en ? 'Recibida y validada' : 'Recibida · pendiente de validar contenido'">
            <span class="hub-etapa-movil--solo-escritorio">{{ $solicitud->contenido_validado_en ? 'Curaduría ya puede continuar con el acta final.' : 'Comprueba si el contenido recibido corresponde a la solicitud.' }}</span>
        </flux:callout>
        @if($flujo->puedeValidarContenido())
            <flux:button variant="primary" class="w-full sm:w-auto" :href="route('depositos.ingreso.contenido', $solicitud->id)" wire:navigate>
                <span class="hub-etapa-movil--solo-escritorio">Registrar y validar contenido</span><span class="hub-etapa-movil--solo-telefono">Validar contenido</span>
            </flux:button>
        @endif
    @elseif($solicitud->estado !== 'Aprobada Documentalmente')
        <flux:callout variant="warning" heading="Documento sin aprobación vigente">Estado del expediente: {{ $solicitud->estado }}. No puede recibirse el material.</flux:callout>
    @else
        <flux:callout variant="success" heading="QR auténtico · solicitud aprobada">El enlace está autenticado por HubDigital y corresponde a este expediente. Compara estas características con el documento y el material presentado.</flux:callout>
    @endif
    </div>
    <details class="hub-recepcion-detalle hub-qr-expediente space-y-3" open x-data x-init="$el.open = matchMedia('(min-width: 768px)').matches"
        x-on:resize.window="if (matchMedia('(min-width: 768px)').matches) $el.open = true">
        <summary>Datos del expediente</summary>
        <dl class="grid gap-4 rounded-lg border border-border p-4 sm:grid-cols-2">
            @foreach(['Titular' => $solicitud->solicitud_nombre_permiso ?: $solicitud->nombre_investigador_documento, 'Proyecto' => $solicitud->solicitud_proyecto, 'Institución' => $solicitud->solicitud_institucion, 'Grupo' => $solicitud->grupo_animal ?: $solicitud->solicitud_grupo, 'Lotes' => $solicitud->nro_lotes, 'Individuos' => $solicitud->nro_individuos, 'Localidad' => $solicitud->localidad, 'Permiso recolección' => $solicitud->nro_permiso_recoleccion, 'Permiso movilización' => $solicitud->nro_permiso_movilizacion] as $nombre => $valor)
                <div><dt class="text-sm text-text-secondary">{{ $nombre }}</dt><dd class="break-words font-semibold">{{ $valor ?? 'No declarado' }}</dd></div>
            @endforeach
        </dl>
        @if($solicitud->documento_ingreso_ruta && !$solicitud->recepcion_qr_rechazada_en)
            <a class="text-science-blue underline" href="{{ route('depositos.ingreso.documento', ['id' => $solicitud->id, 'ver' => 1]) }}" target="_blank" rel="noopener">Ver PDF de ingreso</a>
        @endif
    </details>
    <a class="hub-qr-finalizar" href="{{ route('dashboard') }}" wire:navigate>Finalizar</a>
    @if($registrable)
        <x-hoja-accion-movil id="hub-recibir-lote" titulo="Registrar recepción">
            <form wire:submit="aprobar" @class(['hub-recepcion-formulario space-y-3 rounded-lg border border-border p-4', 'hub-etapa-movil--solo-escritorio' => $mostrarRechazo])>
                <div class="hub-hoja-movil__contenido hub-hoja-accion__campos space-y-3">
                    <flux:input type="number" min="1" max="100000" inputmode="numeric" wire:model="frascosRecibidos" label="Frascos recibidos" :required="$solicitud->entrega_frascos !== null" />
                    <flux:textarea wire:model="observacionRecepcion" label="Observación de la recepción" rows="2" maxlength="3000" />
                    <flux:error name="recepcion" />
                </div>
                <div class="hub-hoja-movil__pie grid gap-3 sm:grid-cols-2">
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled">Recibir material</flux:button>
                    @if(! $solicitud->recepcion_qr_en)<flux:button type="button" variant="danger" wire:click="$set('mostrarRechazo', true)" wire:loading.attr="disabled">No recibir entrega</flux:button>@endif
                </div>
            </form>
            @if($mostrarRechazo)
                <form wire:submit="rechazar" class="hub-recepcion-formulario space-y-3 rounded-lg border border-border p-4">
                    <div class="hub-hoja-movil__contenido hub-hoja-accion__campos">
                        <flux:textarea wire:model="motivo" label="Motivo de no recepción" rows="3" required maxlength="3000" />
                    </div>
                    <div class="hub-hoja-movil__pie flex flex-wrap gap-3">
                        <flux:button type="submit" variant="danger" wire:loading.attr="disabled">Confirmar entrega no recibida</flux:button>
                        <flux:button type="button" wire:click="$set('mostrarRechazo', false)">Cancelar</flux:button>
                    </div>
                </form>
            @endif
        </x-hoja-accion-movil>
    @endif
    @if($solicitud->historial_entregas)
        <details class="rounded-lg border border-border p-4"><summary>Historial de entregas</summary>
            <ul class="mt-3 space-y-2">@foreach($solicitud->historial_entregas as $evento)
                <li>@fechaEc(\Carbon\CarbonImmutable::parse($evento['fecha_utc'])) · {{ str_replace('_', ' ', $evento['decision']) }}
                    @isset($evento['frascos_recibidos']) · {{ $evento['frascos_recibidos'] }} frascos recibidos @endisset
                    @if($evento['motivo'] !== '') · {{ $evento['motivo'] }} @endif
                </li>
            @endforeach</ul>
        </details>
    @endif
</div>
