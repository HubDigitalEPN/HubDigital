<div class="hub-transactional-ui hub-depositos-ui hub-workspace space-y-5 p-4 sm:p-6">

    <flux:breadcrumbs class="hub-form-breadcrumbs">
        <flux:breadcrumbs.item wire:navigate href="{{ route('prestamos.investigador.mis-depositos') }}">
            Mis depósitos
        </flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ $deposito?->numero ?? 'Detalle' }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    @if(!$deposito)
        <flux:callout data-hub-feedback="danger" variant="danger" icon="exclamation-triangle">Solicitud no encontrada.</flux:callout>
    @else
        @php
            $badgeVariant = match($deposito->estado) {
                'Pendiente de Revisión por Curaduría' => 'info',
                'Pausada para Asesoría'   => 'warning',
                'Aprobada Documentalmente'            => 'success',
                'Requiere Corrección'                 => 'warning',
                'Rechazada', 'Rechazo Permanente'     => 'danger',
                default                               => 'ghost',
            };
        @endphp

        <p role="status" class="font-semibold">{{ $deposito->estadoPresentacion() }}</p>
        @if($ingresoPendiente)
            <p class="text-sm text-text-secondary" data-estado-aviso-ingreso>
                Aviso del documento de ingreso:
                {{ match($ingresoPendiente->estado) {
                    'completado' => 'Aceptado por el transporte de correo; esto no confirma la llegada a la bandeja del destinatario.',
                    'fallido' => 'No se pudo completar. Curaduría debe revisar y reintentar.',
                    'revision_necesaria' => 'Resultado del correo incierto. Curaduría debe verificarlo antes de reenviar.',
                    'cancelado' => 'Cancelado: la aprobación ya no está vigente.',
                    default => 'Pendiente de preparar o enviar. Puedes descargar el documento desde este expediente.',
                } }}
            </p>
        @endif
        @if($deposito->documento_ingreso_ruta && !$deposito->flujoIngreso()->puedeRecibir())
            <a href="{{ route('depositos.ingreso.documento', $deposito->id) }}" class="text-science-blue underline" target="_blank" rel="noopener">Consultar documento de ingreso del expediente</a>
        @endif
        @if($deposito->recepcion_qr_rechazada_en)
            <flux:callout variant="warning" heading="Entrega no recibida">{{ $deposito->recepcion_qr_motivo }}. El Curador debe autorizar un nuevo intento.</flux:callout>
        @endif


        @if($deposito->recepcion_qr_en)
            <flux:callout variant="success" :heading="$deposito->contenido_validado_en ? 'Recibida y validada' : 'Recibida · pendiente de validación técnica'">El Técnico registró la entrega del material físico.</flux:callout>
        @endif
        <div class="hub-deposit-detail-grid">

            {{-- Columna principal --}}
            <div class="hub-deposit-detail-content">

                {{-- Devolución para corrección (rechazo subsanable) --}}
                @if($deposito->estado === 'Requiere Corrección')
                    <div class="rounded-lg border border-warning/40 bg-warning/5 p-5 space-y-4">
                        <div class="flex items-start gap-3">
                            <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-warning text-white">
                                <flux:icon name="exclamation-triangle" class="size-4" />
                            </div>
                            <div class="min-w-0 space-y-1">
                                <flux:heading size="base" level="2" class="font-display text-warning">La curaduría devolvió tu solicitud para corrección</flux:heading>
                                @if($deposito->comentario_curador)
                                    <p class="text-sm text-text-primary leading-relaxed">
                                        <span class="font-medium">Observaciones del curador:</span> {{ $deposito->comentario_curador }}
                                    </p>
                                @else

                                @endif
                            </div>
                        </div>
                        <flux:button wire:navigate href="{{ route('prestamos.investigador.deposito.corregir', $deposito->id) }}"
                            variant="primary" icon="pencil-square" class="w-full sm:w-auto">
                            Corregir y reenviar
                        </flux:button>
                    </div>
                @elseif($deposito->estado === 'Rechazo Permanente')
                    <div class="rounded-lg border border-error/40 bg-error/5 p-5">
                        <div class="flex items-start gap-3">
                            <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-error text-white">
                                <flux:icon name="x-circle" class="size-4" />
                            </div>
                            <div class="min-w-0 space-y-1">
                                <flux:heading size="base" level="2" class="font-display text-error">Solicitud rechazada de forma definitiva</flux:heading>
                                @if($deposito->comentario_curador)
                                    <p class="text-sm text-text-primary leading-relaxed">
                                        <span class="font-medium">Motivo:</span> {{ $deposito->comentario_curador }}
                                    </p>
                                @endif
                                <p class="text-xs text-text-secondary">Esta decisión es final y la solicitud no admite corrección.</p>
                            </div>
                        </div>
                    </div>
                @endif

                {{-- Código QR del lote (solicitud aprobada) --}}
                @if($deposito->flujoIngreso()->puedeCoordinarEntrega())
                    <div class="rounded-lg border border-success/40 bg-success/5 shadow-sm overflow-visible">
                        <div class="px-5 py-4 border-b border-success/30 flex items-center gap-3">
                            <div class="flex h-8 w-8 items-center justify-center rounded-full bg-success text-white shrink-0">
                                <flux:icon name="qr-code" class="size-4" />
                            </div>
                            <div>
                                <flux:heading size="base" level="2" class="font-display">¡Solicitud aprobada! Tu Código QR está listo</flux:heading>

                            </div>
                        </div>
                        <div class="p-5 flex flex-col items-center gap-4 sm:flex-row sm:items-center sm:justify-between">
                            <x-gestionprestamosrecepciones::codigo-qr :codigo="$deposito->codigo_qr"
                                :contenido="route('prestamos.lote.resolver', $deposito->codigo_qr)" :tamanio="150" />
                            <div class="flex w-full flex-col gap-2 sm:w-auto">
                                <a href="{{ route('depositos.ingreso.documento', $deposito->id) }}" target="_blank" rel="noopener"
                                    class="inline-flex items-center justify-center gap-2 rounded-lg bg-blue-navy px-5 py-2.5 text-sm font-medium text-white! hover:opacity-90 transition-opacity">
                                    <flux:icon name="printer" class="size-4 text-white!" />
                                    Descargar documento de ingreso
                                </a>
                                <p class="max-w-xs text-xs text-text-secondary">Documento de ingreso con QR único. Preséntalo junto con el material físico.</p>

                                @if($deposito->tipo_tramite === 'Donación' && $actaTransferenciaDisponible)
                                    <a href="{{ route('prestamos.deposito.acta', $deposito->id) }}"
                                        target="_blank" rel="noopener"
                                        class="inline-flex items-center justify-center gap-2 rounded-lg border border-border px-5 py-2.5 text-sm font-medium text-text-secondary hover:border-science-blue hover:text-science-blue transition-colors">
                                        <flux:icon name="document-check" class="size-4" />
                                        Acta de transferencia
                                    </a>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif

                {{-- Consideraciones para la entrega física (desde la aprobación hasta que la recepción se finalice) --}}
                @php
                    $recepcionFinalizada = isset($recepcion) && in_array(
                        $recepcion?->estadoRecepcion,
                        ['Verificado Físicamente', 'Verificado con Observaciones'],
                        true,
                    );
                @endphp
                @if($deposito->flujoIngreso()->puedeRecibir())
                    <section class="rounded-lg border border-science-blue/30 bg-science-blue/5 p-5 shadow-sm" aria-labelledby="entrega-fisica">
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                            <div class="flex gap-3">
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-science-blue text-white"><flux:icon name="truck" class="size-5" /></span>
                                <div>
                                    <h2 id="entrega-fisica" class="font-display text-lg font-semibold text-blue-navy">Entrega física a la EPN</h2>
                                    @if($deposito->entrega_programada_para)
                                        <p class="mt-1 text-sm text-text-secondary">{{ $deposito->flujoIngreso()->etiquetaEntrega() }} para <strong class="text-text-primary">@fechaEc($deposito->entrega_programada_para, 'd/m/Y H:i')</strong> (hora de Ecuador).</p>
                                        @if($deposito->entrega_frascos)<p class="mt-1 text-sm">Frascos previstos: {{ $deposito->entrega_frascos }}</p>@endif
                                        @if($deposito->entrega_nota)<p class="mt-1 text-sm text-text-secondary">Nota para recepción: {{ $deposito->entrega_nota }}</p>@endif
                                    @else

                                    @endif
                                </div>
                            </div>
                            <div class="flex flex-col gap-2 sm:items-end">
                                @if($deposito->entrega_estado === 'alternativa')
                                    <flux:button wire:click="confirmarAlternativa" variant="primary" wire:loading.attr="disabled">Confirmar fecha propuesta</flux:button>
                                @endif
                                <flux:button wire:click="$toggle('mostrarEntrega')" icon="calendar-days" class="w-full sm:w-auto">{{ $deposito->flujoIngreso()->discrepaContenido() ? 'Proponer nueva entrega' : ($deposito->entrega_programada_para ? 'Proponer otra fecha' : 'Anunciar entrega') }}</flux:button>
                            </div>
                        </div>
                        @if($mostrarEntrega)
                            <form wire:submit="anunciarEntrega" class="mt-5 grid gap-4 border-t border-science-blue/20 pt-5 md:grid-cols-2 md:items-end">
                                <flux:field><flux:label>Fecha y hora prevista</flux:label><input type="datetime-local" wire:model="entregaProgramadaPara" min="{{ now(\Modules\GestionPrestamosRecepciones\Presentation\Support\FechaEcuador::ZONA)->format('Y-m-d\\TH:i') }}" class="w-full rounded-lg border border-border bg-white px-3 py-2 text-sm" required /><flux:error name="entregaProgramadaPara" /></flux:field>
                                <flux:input wire:model="entregaFrascos" type="number" min="1" max="100000" required label="Número de frascos" description="Cantidad de frascos de vidrio que entregarás." />
                                <flux:textarea wire:model="entregaNota" rows="2" maxlength="500" label="Nota para Recepción EPN (opcional)" placeholder="Material delicado o particularidades de traslado." />
                                <flux:button type="submit" variant="primary" icon="paper-airplane" wire:loading.attr="disabled">Enviar aviso</flux:button>
                            </form>
                        @endif
                    </section>
                @endif
                @if($deposito->flujoIngreso()->puedeRecibir())
                    <div class="rounded-lg border-2 border-warning/40 bg-surface shadow-sm overflow-visible">
                        <div class="px-5 py-4 border-b border-warning/20 bg-warning/5 flex items-start gap-3">
                            <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-warning/15 text-warning">
                                <flux:icon name="exclamation-triangle" variant="outline" class="size-5" />
                            </div>
                            <div>
                                <flux:heading size="base" level="2" class="font-display text-warning">Importante: consideraciones para la entrega física</flux:heading>

                            </div>
                        </div>

                        <div class="p-5 space-y-5">
                            {{-- Certificado por proyecto --}}
                            <div class="flex items-center gap-3 rounded-lg bg-bio-green/5 border border-bio-green/20 px-4 py-3">
                                <flux:icon name="document-check" variant="outline" class="size-5 text-bio-green shrink-0" />
                                <p class="text-sm font-medium text-text-primary">Se emitirá un certificado por cada proyecto.</p>
                            </div>

                            {{-- Cajas entomológicas --}}
                            <div class="space-y-3">
                                <div class="flex items-center gap-2">
                                    <flux:icon name="archive-box" variant="outline" class="size-4 text-text-secondary shrink-0" />
                                    <flux:heading size="sm" class="font-display">Cajas entomológicas</flux:heading>
                                </div>
                                <p class="whitespace-pre-line text-sm text-text-secondary leading-relaxed">{{ \App\Support\PortalCopy::text('depositos.entrega_cajas') }}</p>
                                <p class="whitespace-pre-line text-sm text-text-secondary leading-relaxed">{{ \App\Support\PortalCopy::text('depositos.entrega_cajas_detalle') }}</p>
                                <p class="text-xs text-text-secondary">Dudas sobre las cajas o dónde adquirirlas: <a href="{{ 'mailto:'.\App\Support\PortalCopy::text('depositos.entrega_contacto') }}" class="font-semibold text-science-blue underline">{{ \App\Support\PortalCopy::text('depositos.entrega_contacto') }}</a>.</p>
                            </div>

                            <flux:separator />

                            {{-- Material en alcohol --}}
                            <details class="group">
                                <summary class="flex cursor-pointer items-center justify-between gap-3 list-none">
                                    <span class="flex items-center gap-2">
                                        <flux:icon name="beaker" variant="outline" class="size-4 text-text-secondary shrink-0" />
                                        <flux:heading size="sm" class="font-display">Material en alcohol</flux:heading>
                                    </span>
                                    <flux:icon name="chevron-down" class="size-4 text-text-secondary transition-transform group-open:rotate-180" />
                                </summary>
                                <div class="mt-3 space-y-2 text-sm text-text-secondary leading-relaxed">
                                    <p>Corresponde a especímenes de cuerpo blando (larvas o ninfas de macroinvertebrados acuáticos, o especímenes que no pudieron montarse en alfileres).</p>
                                    <ul class="space-y-2 pl-1">
                                        <li class="flex gap-2"><flux:icon name="check" class="size-4 text-bio-green shrink-0 mt-0.5" /><span>Individualiza cada espécimen en frascos plásticos pequeños (p. ej. tubos de 1.5 ml con tapa rosca hermética), agrúpalos por lote o sitio dentro de un frasco contenedor de vidrio de boca ancha (100–200 ml) con tapa hermética, y preserva en <span class="font-medium text-text-primary">alcohol al 75%</span>. Alternativa: entregar los tubos en cajas portaviales.</span></li>
                                        <li class="flex gap-2"><flux:icon name="check" class="size-4 text-bio-green shrink-0 mt-0.5" /><span>Cada tubo de 1.5 ml lleva dos etiquetas. <span class="font-medium text-text-primary">Colección</span>: país, administración política 1, localidad específica, coordenadas en grados decimales, método y fecha de colección, colector. <span class="font-medium text-text-primary">Identificación</span>: familia, género, especie (si es posible) y nombre abreviado de quien identificó.</span></li>
                                        <li class="flex gap-2"><flux:icon name="check" class="size-4 text-bio-green shrink-0 mt-0.5" /><span>En la pared exterior de cada frasco contenedor van dos etiquetas: la de colección (misma información) y la de identificación indicando solo el/los órdenes de insectos representados.</span></li>
                                        <li class="flex gap-2"><flux:icon name="check" class="size-4 text-bio-green shrink-0 mt-0.5" /><span>Etiquetas impresas en láser sobre papel bond blanco, preferentemente de 75–105 gramos.</span></li>
                                    </ul>
                                </div>
                            </details>

                            <flux:separator />

                            {{-- Material en seco --}}
                            <details class="group">
                                <summary class="flex cursor-pointer items-center justify-between gap-3 list-none">
                                    <span class="flex items-center gap-2">
                                        <flux:icon name="bug-ant" variant="outline" class="size-4 text-text-secondary shrink-0" />
                                        <flux:heading size="sm" class="font-display">Material en seco</flux:heading>
                                    </span>
                                    <flux:icon name="chevron-down" class="size-4 text-text-secondary transition-transform group-open:rotate-180" />
                                </summary>
                                <div class="mt-3 space-y-2 text-sm text-text-secondary leading-relaxed">
                                    <p>Corresponde a especímenes de cuerpo duro (insectos adultos como escarabajos u hormigas, o caparazones de moluscos).</p>
                                    <ul class="space-y-2 pl-1">
                                        <li class="flex gap-2"><flux:icon name="check" class="size-4 text-bio-green shrink-0 mt-0.5" /><span>Los especímenes montados en alfileres deben llevar <span class="font-medium text-text-primary">tres etiquetas</span>.</span></li>
                                        <li class="flex gap-2"><flux:icon name="check" class="size-4 text-bio-green shrink-0 mt-0.5" /><span>Sigue las normas de etiquetado del Laboratorio (tipo de papel, modelo de etiquetas, alfileres y montaje) requeridas para la recepción.</span></li>
                                    </ul>
                                </div>
                            </details>

                            <flux:separator />

                            {{-- Definición de lote --}}
                            <details class="group">
                                <summary class="flex cursor-pointer items-center justify-between gap-3 list-none">
                                    <span class="flex items-center gap-2">
                                        <flux:icon name="information-circle" variant="outline" class="size-4 text-text-secondary shrink-0" />
                                        <flux:heading size="sm" class="font-display">¿Qué es un lote?</flux:heading>
                                    </span>
                                    <flux:icon name="chevron-down" class="size-4 text-text-secondary transition-transform group-open:rotate-180" />
                                </summary>
                                <div class="mt-3 space-y-3 text-sm text-text-secondary leading-relaxed">
                                    <p>Conjunto de especímenes recolectados en una localidad y en días específicos.</p>
                                    <div class="rounded-lg bg-bg-main border border-border px-4 py-3 space-y-2">
                                        <p class="text-xs font-semibold uppercase tracking-wide text-text-secondary">Ejemplos</p>
                                        <p>En Lumbaquí (Sucumbíos) se recolectaron 250 especímenes los días 12 y 13 de junio de 2022. <span class="font-medium text-text-primary">Total de lotes = 2.</span></p>
                                        <p>En San Isidro (Morona Santiago), Puyo (Pastaza) y El Pangui (Zamora Chinchipe) se recolectaron 1200 especímenes: San Isidro el 15 y 16 de marzo; Puyo el 2 de abril; El Pangui el 10 y 11 de abril. <span class="font-medium text-text-primary">Total de lotes = 5.</span></p>
                                    </div>
                                </div>
                            </details>
                        </div>
                    </div>
                @endif

                {{-- Estado de la recepción física del lote --}}
                @if(isset($recepcion) && $recepcion?->recepcionIniciada)
                    @php
                        $estiloRecepcion = match($recepcion->estadoRecepcion) {
                            'Verificado Físicamente' => ['green', 'check-badge', 'text-success', 'border-success/30', 'bg-success/5'],
                            'Verificado con Observaciones' => ['amber', 'exclamation-triangle', 'text-warning', 'border-warning/30', 'bg-warning/5'],
                            'Recepción Suspendida' => ['red', 'arrow-path', 'text-error', 'border-error/30', 'bg-error/5'],
                            default => ['sky', 'clock', 'text-info', 'border-border', 'bg-surface'],
                        };
                    @endphp
                    <div class="rounded-lg border {{ $estiloRecepcion[3] }} {{ $estiloRecepcion[4] }} shadow-sm p-5 space-y-3">
                        <div class="flex items-start gap-3">
                            <flux:icon name="{{ $estiloRecepcion[1] }}" variant="outline" class="size-6 shrink-0 {{ $estiloRecepcion[2] }}" />
                            <div class="space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <flux:heading size="sm">Recepción física</flux:heading>
                                    <flux:badge size="sm" color="{{ $estiloRecepcion[0] }}">{{ $recepcion->estadoRecepcion }}</flux:badge>
                                </div>

                                @if($recepcion->estadoRecepcion === 'En Verificación')
                                    @if($deposito->flujoIngreso()->discrepaContenido())
                                        @php
                                            $discrepancia = collect($deposito->historial_entregas)->last(fn ($evento) => $evento['decision'] === 'discrepancia_de_contenido');
                                        @endphp
                                        <flux:text class="text-warning text-sm">Discrepancia de contenido: {{ $discrepancia['motivo'] }}</flux:text>
                                    @else
                                        <flux:text class="text-text-secondary text-sm">Recepción EPN registró la entrega. El contenido está pendiente de revisión técnica.</flux:text>
                                    @endif
                                @elseif($recepcion->estadoRecepcion === 'Recepción Suspendida')
                                    <flux:text class="text-text-secondary text-sm">
                                        Anomalía: <span class="font-medium text-text-primary">{{ $recepcion->motivoFallo }}</span>.
                                        Acción correctiva: <span class="font-medium text-text-primary">{{ $recepcion->accionCorrectiva }}</span>.
                                    </flux:text>
                                @elseif($deposito->estado === 'Devuelta')
                                    <flux:text class="text-text-secondary text-sm">
                                        Tus muestras fueron
                                        <span class="font-medium text-text-primary">devueltas al depositante</span>
                                        y ya no forman parte de la colección.
                                    </flux:text>
                                @elseif($recepcion->actaFirmada)
                                    <flux:text class="text-text-secondary text-sm">
                                        El acta final fue firmada y tus muestras ingresaron a la colección en estado
                                        <span class="font-medium text-text-primary">{{ $recepcion->estadoColeccion ?? '—' }}</span>.
                                    </flux:text>
                                @else
                                    <flux:text class="text-text-secondary text-sm">
                                        Tus muestras fueron recibidas y constatadas por EPN. Curaduría debe generar y
                                        firmar el acta final antes de su ingreso a la colección.
                                    </flux:text>
                                @endif
                            </div>
                        </div>

                        @if($deposito->entrega_frascos_recibidos !== null)
                            <p class="text-sm">
                                Frascos recibidos: <strong>{{ $deposito->entrega_frascos_recibidos }}</strong>
                                @if($deposito->entrega_frascos !== null)
                                    de {{ $deposito->entrega_frascos }} previstos
                                @endif
                            </p>
                        @endif

                        @if($recepcion->observaciones !== [])
                            <ul class="ml-9 space-y-1 text-sm text-text-primary">
                                @foreach($recepcion->observaciones as $observacion)
                                    <li class="flex items-start gap-2">
                                        <flux:icon name="exclamation-triangle" variant="outline" class="size-4 text-warning shrink-0 mt-0.5" />
                                        {{ $observacion }}
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif

                {{-- Acta de Recepción firmada electrónicamente (disponible tras la firma del curador) --}}
                @if(isset($recepcion) && $recepcion?->actaFirmada && $deposito->recepcionLote?->actaDisponibleParaDepositante())
                    <div class="rounded-lg border border-success/30 bg-success/5 shadow-sm overflow-visible">
                        <div class="p-5 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="flex items-start gap-3">
                                <flux:icon name="shield-check" variant="outline" class="size-6 shrink-0 text-success" />
                                <div>
                                    <flux:heading size="sm">Acta de recepción-depósito</flux:heading>

                                </div>
                            </div>
                            <a href="{{ route('prestamos.deposito.acta-recepcion', $deposito->id) }}"
                                target="_blank" rel="noopener"
                                class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-bio-green! px-5 py-2.5 text-sm font-medium text-white! hover:opacity-90 transition-opacity sm:w-auto">
                                <flux:icon name="document-arrow-down" class="size-4 text-white!" />
                                Descargar acta firmada
                            </a>
                        </div>
                    </div>
                @endif

                {{-- Encabezado --}}
                <div class="hub-deposit-panel hub-deposit-panel--summary rounded-lg border border-border bg-surface shadow-sm p-5 space-y-4">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <flux:heading size="xl" level="1" class="font-display">
                                Solicitud de {{ mb_strtolower($deposito->tipo_tramite) }}
                            </flux:heading>
                            <p class="font-mono text-xs text-text-secondary mt-1">{{ $deposito->numero }}</p>
                        </div>
                        <flux:badge :variant="$badgeVariant">{{ $deposito->estado }}</flux:badge>
                    </div>
                    <flux:separator />

                    <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-x-6 sm:gap-y-4 text-sm">
                        <div>
                            <dt class="text-text-secondary">Tipo de trámite</dt>
                            <dd class="font-medium text-text-primary mt-0.5">{{ $deposito->tipo_tramite }}</dd>
                        </div>
                        <div>
                            <dt class="text-text-secondary">Fecha de registro</dt>
                            <dd class="font-medium text-text-primary mt-0.5">@fechaEc($deposito->created_at)</dd>
                        </div>
                        @if($deposito->origen_recoleccion)
                            <div>
                                <dt class="text-text-secondary">Origen de recolección</dt>
                                <dd class="font-medium text-text-primary mt-0.5">{{ $deposito->origen_recoleccion }}</dd>
                            </div>
                        @endif
                        @if($deposito->situacion_regulatoria)
                            <div>
                                <dt class="text-text-secondary">Situación regulatoria</dt>
                                <dd class="font-medium text-text-primary mt-0.5">{{ $deposito->situacion_regulatoria }}</dd>
                            </div>
                        @endif
                        @if($deposito->provincia_origen)
                            <div>
                                <dt class="text-text-secondary">Provincia de origen</dt>
                                <dd class="font-medium text-text-primary mt-0.5">{{ $deposito->provincia_origen }}</dd>
                            </div>
                        @endif
                        @if($deposito->localidad_origen_codigo)
                            @php $origenLocalidad = \App\Support\CatalogoLocalidadesEcuador::buscar($deposito->provincia_origen ?? '', $deposito->localidad_origen_codigo, false); @endphp
                            <div><dt class="text-text-secondary">Localidad de origen</dt><dd class="font-medium text-text-primary mt-0.5">{{ $origenLocalidad?->nombre ?? 'Localidad pendiente de actualizar' }}</dd></div>
                        @endif
                        @if($deposito->localidad)
                            <div>
                                <dt class="text-text-secondary">Localidad</dt>
                                <dd class="font-medium text-text-primary mt-0.5">{{ $deposito->localidad }}</dd>
                            </div>
                        @endif
                    </dl>
                </div>

                {{-- Datos integrados de documentación --}}
                @php
                    $tieneDatos = $deposito->nro_permiso_recoleccion
                        || $deposito->nro_permiso_movilizacion
                        || $deposito->grupo_animal
                        || $deposito->origen_donacion;
                @endphp

                @if($tieneDatos)
                    <div class="hub-deposit-panel hub-deposit-panel--documents rounded-lg border border-border bg-surface shadow-sm p-5 space-y-4">
                        <flux:heading size="lg" level="2" class="font-display">Datos de documentación oficial</flux:heading>
                        <flux:separator />
                        <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-x-6 sm:gap-y-4 text-sm">
                            @if($deposito->nro_permiso_recoleccion)
                                <div>
                                    <dt class="text-text-secondary">N.º permiso recolección</dt>
                                    <dd class="font-mono font-medium text-text-primary mt-0.5">{{ $deposito->nro_permiso_recoleccion }}</dd>
                                </div>
                            @endif
                            @if($deposito->nro_permiso_movilizacion)
                                <div>
                                    <dt class="text-text-secondary">N.º permiso movilización</dt>
                                    <dd class="font-mono font-medium text-text-primary mt-0.5">{{ $deposito->nro_permiso_movilizacion }}</dd>
                                </div>
                            @endif
                            @if($deposito->grupo_animal)
                                <div>
                                    <dt class="text-text-secondary">Grupo animal</dt>
                                    <dd class="font-medium text-text-primary mt-0.5 italic font-serif">{{ $deposito->grupo_animal }}</dd>
                                </div>
                            @endif
                            @if($deposito->origen_donacion)
                                <div class="col-span-2">
                                    <dt class="text-text-secondary">Origen de donación</dt>
                                    <dd class="font-medium text-text-primary mt-0.5">{{ $deposito->origen_donacion }}</dd>
                                </div>
                            @endif
                        </dl>
                    </div>
                @endif

                {{-- Matriz de especímenes --}}
                @if($matriz)
                    @php
                        $registros        = $matriz->registros();
                        $totalRegistros   = count($registros);
                        $validados        = 0;
                        $listaCorregidos  = [];
                        $listaRevision    = [];

                        foreach ($registros as $reg) {
                            $estadoReg = $reg->estado()->value;
                            if (in_array($estadoReg, ['Validado Técnicamente', 'Corregido por Sugerencia'], true)) {
                                $validados++;
                            }
                            if ($estadoReg === 'Corregido por Sugerencia') {
                                $listaCorregidos[] = $reg;
                            }
                            if ($estadoReg === 'Validación Manual por Curaduría') {
                                $listaRevision[] = $reg;
                            }
                        }

                        // Correcciones que curaduría aplicó sobre celdas con formato anómalo.
                        // Se muestran siempre: el depositante firmó esta matriz y tiene derecho
                        // a saber qué se tocó después, quién y cuándo.
                        $correccionesCuraduria = [];
                        foreach ($registros as $reg) {
                            foreach ($reg->correccionesCuratoriales() as $c) {
                                $correccionesCuraduria[] = $c + ['especie' => $reg->nombreCientifico()];
                            }
                        }

                        $nCorregidos     = count($listaCorregidos);
                        $nRevision       = count($listaRevision);
                        $sinExcepciones  = $nCorregidos === 0 && $nRevision === 0;
                        $limite          = 8;

                        $estadoMatrizValor = $matriz->estado()->value;
                        [$estadoBadgeBg, $estadoBadgeText, $estadoBadgeBorder, $estadoBadgeIcon] = match($estadoMatrizValor) {
                            'Validada Técnicamente' => ['bg-success/10', 'text-success', 'border-success/30', 'check-circle'],
                            'Cargada con Alertas'   => ['bg-warning/10', 'text-warning', 'border-warning/30', 'exclamation-triangle'],
                            default                 => ['bg-info/10', 'text-info', 'border-info/30', 'clock'],
                        };
                    @endphp

                    <div class="hub-deposit-panel hub-deposit-panel--matrix rounded-lg border border-border bg-surface shadow-sm p-5 space-y-4">
                        {{-- Encabezado --}}
                        <div class="flex items-center justify-between gap-3">
                            <flux:heading size="lg" level="2" class="font-display">Matriz de especímenes</flux:heading>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold border {{ $estadoBadgeBg }} {{ $estadoBadgeBorder }} {{ $estadoBadgeText }}">
                                <flux:icon name="{{ $estadoBadgeIcon }}" class="size-3.5" />
                                {{ $estadoMatrizValor }}
                            </span>
                        </div>
                        <flux:separator />

                        {{-- Correcciones aplicadas por curaduría sobre celdas con formato anómalo.
                             Transparencia obligatoria: el depositante firmó esta matriz. --}}
                        @if($correccionesCuraduria !== [])
                            <div class="rounded-lg border border-info/30 bg-info/5 p-4 space-y-2.5">
                                <div class="flex items-start gap-2.5">
                                    <flux:icon name="pencil-square" class="size-4 text-info shrink-0 mt-0.5" />
                                    <div>
                                        <p class="text-sm font-medium text-text-primary">
                                            Curaduría corrigió {{ count($correccionesCuraduria) }}
                                            {{ count($correccionesCuraduria) === 1 ? 'dato de formato' : 'datos de formato' }}
                                        </p>

                                    </div>
                                </div>
                                <ul class="space-y-1.5 pl-7">
                                    @foreach($correccionesCuraduria as $c)
                                        <li class="text-xs text-text-secondary">
                                            <span class="font-medium text-text-primary">{{ $c['campo'] }}</span>
                                            en <span class="font-serif italic">{{ $c['especie'] }}</span>:
                                            <span class="line-through">{{ $c['anterior'] ?? '—' }}</span>
                                            <flux:icon name="arrow-right" class="inline size-3" />
                                            <span class="font-medium text-bio-green">{{ $c['nuevo'] }}</span>
                                            <span class="text-text-secondary/70">
                                                · {{ \Modules\GestionPrestamosRecepciones\Presentation\Support\FechaEcuador::formatear(new \DateTimeImmutable($c['corregidoEn'])) }}
                                            </span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        {{-- Contadores --}}
                        <div class="flex flex-wrap gap-2">
                            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium bg-bg-main border border-border text-text-secondary">
                                <flux:icon name="table-cells" class="size-3.5" />
                                {{ $totalRegistros }} {{ $totalRegistros === 1 ? 'espécimen' : 'especímenes' }}
                            </span>
                            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium bg-success/10 border border-success/20 text-success">
                                <flux:icon name="check" class="size-3.5" />
                                {{ $validados }} validados
                            </span>
                            @if($nCorregidos > 0)
                                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium bg-bio-green/10 border border-bio-green/20 text-bio-green">
                                    <flux:icon name="sparkles" class="size-3.5" />
                                    {{ $nCorregidos }} {{ $nCorregidos === 1 ? 'corrección' : 'correcciones' }}
                                </span>
                            @endif
                            @if($nRevision > 0)
                                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium bg-warning/10 border border-warning/20 text-warning">
                                    <flux:icon name="exclamation-triangle" class="size-3.5" />
                                    {{ $nRevision }} revisión curatorial
                                </span>
                            @endif
                        </div>

                        {{-- Sin excepciones: mensaje de éxito limpio --}}
                        @if($sinExcepciones)
                            <div class="flex items-center gap-3 rounded-lg bg-success/5 border border-success/20 px-4 py-3">
                                <flux:icon name="check-circle" class="size-5 text-success shrink-0" />
                                <p class="text-sm text-text-primary">
                                    Todos los especímenes pasaron la validación taxonómica sin observaciones.
                                </p>
                            </div>

                        {{-- Hay excepciones: mostrar solo las que le afectan --}}
                        @else
                            {{-- Correcciones tipográficas --}}
                            @if($nCorregidos > 0)
                                <div class="space-y-2">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-text-secondary">
                                        Nombres corregidos automáticamente
                                    </p>
                                    <div class="rounded-lg border border-border overflow-hidden">
                                        @foreach(array_slice($listaCorregidos, 0, $limite) as $reg)
                                            <div class="flex items-center gap-2 px-4 py-3 border-b border-border last:border-b-0 text-sm">
                                                <span class="font-serif italic text-text-secondary line-through text-xs shrink-0">{{ $reg->nombreCientifico() }}</span>
                                                <flux:icon name="arrow-right" class="size-3 text-text-secondary shrink-0" />
                                                <span class="font-serif italic text-bio-green font-medium">{{ $reg->nombreCorregido() }}</span>
                                            </div>
                                        @endforeach
                                        @if($nCorregidos > $limite)
                                            <div class="px-4 py-2.5 bg-bg-main border-t border-border">
                                                <span class="text-xs text-text-secondary">y {{ $nCorregidos - $limite }} más...</span>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endif

                            {{-- Especies para revisión curatorial --}}
                            @if($nRevision > 0)
                                <div class="space-y-2">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-text-secondary">
                                        Hallazgos para revisión curatorial
                                    </p>
                                    <div class="rounded-lg border border-warning/30 overflow-hidden">
                                        @foreach(array_slice($listaRevision, 0, $limite) as $reg)
                                            <div class="flex items-center justify-between gap-4 px-4 py-3 border-b border-warning/20 last:border-b-0 text-sm bg-warning/5">
                                                <span class="font-serif italic text-text-primary">{{ $reg->nombreCientifico() }}</span>
                                                @if($reg->motivoJustificacion())
                                                    <span class="shrink-0 text-xs text-text-secondary">{{ $reg->motivoJustificacion() }}</span>
                                                @endif
                                            </div>
                                        @endforeach
                                        @if($nRevision > $limite)
                                            <div class="px-4 py-2.5 bg-warning/5 border-t border-warning/20">
                                                <span class="text-xs text-text-secondary">y {{ $nRevision - $limite }} más...</span>
                                            </div>
                                        @endif
                                    </div>
                                    <p class="text-xs text-text-secondary leading-relaxed">
                                        {{ $nRevision === 1 ? 'Esta especie no fue encontrada' : 'Estas especies no fueron encontradas' }} en el catálogo de GBIF. El funcionario responsable {{ $nRevision === 1 ? 'la revisará' : 'las revisará' }} antes de proceder con el depósito.
                                    </p>
                                </div>
                            @endif
                        @endif
                    </div>
                @endif

                {{-- Alerta si retenida --}}
                @if($deposito->estado === 'Pausada para Asesoría')
                    <div class="rounded-xl border border-warning/40 bg-warning/5 p-5 space-y-3">
                        <div class="flex items-center gap-3">
                            <div class="flex size-9 shrink-0 items-center justify-center rounded-full bg-warning/15">
                                <flux:icon name="pause-circle" class="size-5 text-warning" />
                            </div>
                            <p class="text-sm font-semibold text-text-primary">En espera de asesoría curatorial</p>
                        </div>

                    </div>
                @endif

            </div>

            {{-- Timeline lateral --}}
            <div class="hub-deposit-panel hub-deposit-panel--history rounded-lg border border-border bg-surface shadow-sm p-5 space-y-3 h-fit">
                <flux:heading size="lg" level="2" class="font-display">Historial</flux:heading>
                <flux:separator />

                <div class="mt-3 space-y-0">
                    <x-gestionprestamosrecepciones::timeline-event
                        :fecha="\Modules\GestionPrestamosRecepciones\Presentation\Support\FechaEcuador::formatear($deposito->created_at)"
                        titulo="Solicitud registrada"
                        :ultimo="$deposito->estado === 'En Borrador'" />

                    @if($matriz && $matriz->estado()->value !== 'Pendiente')
                        <x-gestionprestamosrecepciones::timeline-event
                            :fecha="\Modules\GestionPrestamosRecepciones\Presentation\Support\FechaEcuador::formatear($deposito->updated_at)"
                            titulo="Matriz de especímenes procesada"
                            :ultimo="$deposito->estado === 'En Borrador'" />
                    @endif

                    @if($deposito->estado === 'Pausada para Asesoría')
                        <x-gestionprestamosrecepciones::timeline-event
                            :fecha="\Modules\GestionPrestamosRecepciones\Presentation\Support\FechaEcuador::formatear($deposito->updated_at)"
                            titulo="Pausada para asesoría"
                            descripcion="Sin documentación disponible. Funcionario responsable notificado."
                            :ultimo="true" />
                    @endif

                    @if($deposito->estado === 'Pendiente de Revisión por Curaduría')
                        <x-gestionprestamosrecepciones::timeline-event
                            :fecha="\Modules\GestionPrestamosRecepciones\Presentation\Support\FechaEcuador::formatear($deposito->updated_at)"
                            titulo="Documentación cargada"
                            :ultimo="true" />
                    @endif

                    @if($deposito->estado === 'Rechazada')
                        <x-gestionprestamosrecepciones::timeline-event
                            :fecha="\Modules\GestionPrestamosRecepciones\Presentation\Support\FechaEcuador::formatear($deposito->updated_at)"
                            titulo="Solicitud rechazada"
                            :ultimo="true" />
                    @endif
                </div>
            </div>

        </div>
    @endif

</div>
