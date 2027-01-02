@php
    $recibida = in_array($recepcion->estadoRecepcion, ['Verificado Físicamente', 'Verificado con Observaciones'], true);
    $firma = $recepcion->firmaMetadata;
@endphp

<div class="hub-transactional-ui hub-depositos-ui hub-workspace hub-acta-recepcion p-4 sm:p-6 space-y-5" @toast.window="$flux.toast($event.detail.message)">
    <flux:breadcrumbs class="hub-form-breadcrumbs">
        <flux:breadcrumbs.item wire:navigate href="{{ route('prestamos.curador.depositos') }}">Depósitos</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ $recepcion->numeroSolicitud }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>Acta final</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <div class="hub-acta-cabecera">
        <div>
            <flux:heading size="xl" level="1" class="font-display">Acta final de recepción</flux:heading>
            <p class="hub-acta-folio">{{ $recepcion->numeroSolicitud }}</p>
        </div>
    </div>

    @unless($recibida)
        <flux:callout data-hub-feedback="warning" variant="warning" icon="clock">
            <flux:callout.heading>Pendiente de recepción física</flux:callout.heading>
            <flux:callout.text>
                Curaduría podrá generar el acta únicamente cuando Recepción EPN marque el lote como recibido y constatado.
            </flux:callout.text>
        </flux:callout>
    @else
        @if(! $recepcion->actaFirmada)
            <section class="hub-etapa-movil" aria-labelledby="hub-acta-etapa-titulo" x-data>
                @if(! $recepcion->actaEmitida)
                    <p class="hub-etapa-movil__progreso">Paso 1 de 3</p>
                    <h2 id="hub-acta-etapa-titulo">Revisa el borrador</h2>
                    <p>Comprueba los datos y genera el PDF del acta.</p>
                    <flux:button type="button" variant="primary" icon="document-text" aria-haspopup="dialog" aria-controls="hub-borrador-acta"
                        x-on:click="$dispatch('hub-abrir-hoja', {id: 'hub-borrador-acta'})">Revisar borrador</flux:button>
                @else
                    <p class="hub-etapa-movil__progreso">Paso 2 de 3</p>
                    <h2 id="hub-acta-etapa-titulo">Revisa el PDF y firma</h2>
                    @if($originalDisponible)
                        <flux:button type="button" variant="primary" class="hub-acta-acceso-firma" icon="key" aria-haspopup="dialog" aria-controls="hub-firma-acta"
                            wire:dirty.attr="disabled" wire:target="borrador" x-on:click="$dispatch('hub-abrir-hoja', {id: 'hub-firma-acta'})">Firmar acta</flux:button>
                        <div class="hub-etapa-movil__opciones">
                            <flux:button href="{{ route('prestamos.deposito.acta-recepcion', ['id' => $this->id, 'version' => $originalVersion]) }}"
                                target="_blank" rel="noopener" icon="document-text">Ver PDF</flux:button>
                            <flux:button type="button" icon="pencil-square" aria-haspopup="dialog" aria-controls="hub-borrador-acta"
                                x-on:click="$dispatch('hub-abrir-hoja', {id: 'hub-borrador-acta'})">Editar borrador</flux:button>
                        </div>
                        <p wire:dirty wire:target="borrador" role="status">Guarda los cambios del borrador para poder firmar.</p>
                    @endif
                @endif
            </section>
        @else
            <p class="hub-etapa-movil__estado hub-etapa-movil--solo-telefono">{{ $actaPendienteEnvio ? 'Paso 3 de 3 · Envío' : 'Acta finalizada' }}</p>
        @endif

        <details class="hub-recepcion-detalle" open x-data x-init="$el.open = matchMedia('(min-width: 768px)').matches"
            x-on:resize.window="if (matchMedia('(min-width: 768px)').matches) $el.open = true">
            <summary>Datos de recepción</summary>
            <div class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-xl border border-border bg-surface p-4">
                <p class="text-xs uppercase tracking-wide text-text-secondary">Constatado por</p>
                <p class="mt-1 font-medium text-text-primary">{{ $receptor ?? 'Recepción EPN' }}</p>
            </div>
            <div class="rounded-xl border border-border bg-surface p-4">
                <p class="text-xs uppercase tracking-wide text-text-secondary">Fecha de recepción</p>
                <p class="mt-1 font-medium text-text-primary">@fechaEc($recepcion->verificadoEn)</p>
            </div>
            <div class="rounded-xl border border-border bg-surface p-4">
                <p class="text-xs uppercase tracking-wide text-text-secondary">Estado físico</p>
                <p class="mt-1 font-medium text-text-primary">{{ $recepcion->estadoRecepcion }}</p>
            </div>
            </div>
        </details>

        @unless($recepcion->actaFirmada)
            @include('gestionprestamosrecepciones::curador.acta-editor')
        @endunless

        @unless($recepcion->actaEmitida)
            <flux:callout class="hub-etapa-movil--solo-escritorio" data-hub-feedback="info" variant="info" icon="document-text">
                <flux:callout.heading>Revisa el borrador antes de generar la versión para firma.</flux:callout.heading>
            </flux:callout>
        @elseif($recepcion->actaFirmada)
            <flux:callout class="hub-etapa-movil__acta-firmada" data-hub-feedback="success" variant="success" icon="shield-check">
                <flux:callout.heading>Firma electrónica validada</flux:callout.heading>
                <flux:callout.text>
                    Firmante: <strong>{{ data_get($firma, 'certificado.nombre', 'certificado verificado') }}</strong>.
                    @if($actaPendienteEnvio) Pendiente de envío al depositante. @endif
                    @if($actaEnviadaEn) Envío registrado el @fechaEc($actaEnviadaEn). @endif
                </flux:callout.text>
                <x-slot name="actions">
                    <flux:button href="{{ route('prestamos.deposito.acta-recepcion', $this->id) }}"
                        target="_blank" rel="noopener" variant="primary" icon="document-arrow-down">
                        Ver acta firmada
                    </flux:button>
                    @if($actaPendienteEnvio)
                        <flux:button wire:click="enviarActa" wire:confirm="¿Enviar el acta firmada al depositante?" wire:loading.attr="disabled" icon="paper-airplane">Enviar acta</flux:button>
                    @endif
                </x-slot>
            </flux:callout>
        @elseif(! $originalDisponible)
            <flux:callout data-hub-feedback="warning" variant="warning" icon="exclamation-triangle">
                <flux:callout.heading>El original oficial no está disponible</flux:callout.heading>
                <flux:callout.text>
                    No se puede firmar una versión regenerada silenciosamente. Emita una nueva versión y revísela completa antes de firmar.
                </flux:callout.text>
                <x-slot name="actions">
                    <flux:button wire:click="reemitirOriginal({{ $originalVersion }})" wire:loading.attr="disabled" variant="primary" icon="arrow-path">
                        Reemitir versión para revisión
                    </flux:button>
                </x-slot>
            </flux:callout>
        @else
            <div class="hub-acta-firmador rounded-xl border border-border bg-surface shadow-sm overflow-hidden">
                <div class="hub-etapa-movil--solo-escritorio border-b border-border p-5">
                    <flux:heading size="lg" level="2">Firmador HubDigital</flux:heading>
                </div>

                <div class="hub-acta-firmador__cuerpo grid gap-6 p-5 2xl:grid-cols-[minmax(0,2fr)_minmax(16rem,1fr)]" wire:key="firma-acta-{{ $originalReferencia }}"
                    x-on:close.capture="if ($event.target.id === 'hub-firma-acta' && matchMedia('(max-width: 767px)').matches) { limpiarCamposCredenciales(); error = '' }"
                    x-data="hubDigitalFirmador({
                        documentUrl: @js(route('prestamos.deposito.acta-recepcion', $this->id)),
                        uploadUrl: @js(route('prestamos.curador.deposito.acta.firmar', $this->id)),
                        originalReference: @js($originalReferencia),
                        originalSha256: @js($originalSha256),
                        signatureProfile: 'acta-recepcion:curador:v1',
                        reason: 'Aprobación del acta final de recepción de especímenes',
                        location: 'Laboratorio de Invertebrados EPN, Quito, Ecuador'
                    })">
                    <div class="hub-etapa-movil--solo-escritorio min-h-0 overflow-hidden rounded-lg border border-border bg-bg-main">
                        <iframe title="Vista previa del PDF para firma" class="hub-document-viewer min-h-[65vh] w-full"
                            loading="lazy"
                            src="{{ route('prestamos.deposito.acta-recepcion', ['id' => $this->id, 'version' => $originalVersion]) }}"></iframe>
                    </div>

                    <x-hoja-accion-movil id="hub-firma-acta" titulo="Firmar acta" ocupado="estado === 'procesando'">
                        <flux:callout class="hub-etapa-movil--solo-escritorio" data-hub-feedback="info" variant="info" icon="lock-closed">
                            <flux:callout.heading>Firma y verificación con Java</flux:callout.heading>
                            <flux:callout.text>
                                El certificado y la contraseña se entregan temporalmente a Java para firmar el original oficial. Se eliminan al terminar el intento; el expediente conserva el PDF firmado y su validación.
                            </flux:callout.text>
                        </flux:callout>

                        <div class="hub-hoja-movil__contenido hub-hoja-accion__campos space-y-3">
                            <flux:field>
                                <flux:label for="hub-acta-certificado">Certificado electrónico (.p12 o .pfx)</flux:label>
                                <div class="hub-acta-archivo hub-file-picker">
                                    <input id="hub-acta-certificado" x-ref="certificado" type="file" accept=".p12,.pfx,application/x-pkcs12"
                                        x-on:change="nombreCertificado = $el.files[0]?.name ?? ''"
                                        class="hub-acta-credencial block w-full rounded-lg border border-border bg-white p-2.5 text-sm" />
                                    <span class="hub-acta-archivo__control" aria-hidden="true">
                                        <flux:icon name="arrow-up-tray" class="hub-file-picker__icon" aria-hidden="true" />
                                        <span class="hub-file-picker__body">
                                            <span>Seleccionar certificado</span>
                                            <span class="hub-file-picker__detail" x-text="nombreCertificado || '.p12 o .pfx'">.p12 o .pfx</span>
                                        </span>
                                    </span>
                                </div>
                            </flux:field>
                            <flux:field>
                                <flux:label for="hub-acta-clave">Contraseña del certificado</flux:label>
                                <input id="hub-acta-clave" x-ref="clave" type="password" autocomplete="off"
                                    class="hub-acta-credencial block w-full rounded-lg border border-border bg-white p-2.5 text-sm" />
                            </flux:field>
                            <p x-cloak x-show="error" x-text="error" class="text-sm text-error" role="alert"></p>
                        </div>
                        <div class="hub-hoja-movil__pie">
                            <flux:button wire:dirty.attr="disabled" wire:target="borrador" x-on:click="firmar()"
                                x-bind:disabled="estado === 'procesando'" variant="primary" icon="key" class="w-full">
                                <span x-show="estado !== 'procesando'">Firmar electrónicamente</span>
                                <span x-cloak x-show="estado === 'procesando'">Firmando y validando…</span>
                            </flux:button>
                        </div>
                    </x-hoja-accion-movil>
                </div>
            </div>
        @endunless
    @endunless
</div>
