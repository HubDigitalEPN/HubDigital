<div class="hub-request-letter space-y-3" data-hub-inline-feedback>
    @php($camposBloqueados = $this->camposSolicitudBloqueados())
    @php($guardadoR2Confirmado = $this->solicitudR2Confirmada())
    @php($oficioCompleto = $solicitudId && ! $solicitudCambiosPendientes)
    @php($pdfGenerado = $this->pdfSolicitudGenerado())
    @php($puedeFirmar = $oficioCompleto && $pdfGenerado && ! $solicitudFirmada)
    <div class="hub-request-fields {{ $camposBloqueados ? 'hub-request-fields--locked' : '' }}">
        <div class="hub-request-cell hub-request-cell--name" data-wizard-copy="solicitud.nombre_permiso"><flux:input placeholder=" " wire:model="solicitudNombrePermiso" :label="\App\Support\WizardCopy::text('solicitud.nombre_permiso')" maxlength="200" :disabled="$camposBloqueados" required /></div>
        <div class="hub-request-cell hub-request-cell--identification hub-identification-fields">
            <div data-wizard-copy="solicitud.tipo_identificacion"><x-gestionprestamosrecepciones::lov-popup :diferir="true" campo="solicitudTipoIdentificacion" :label="\App\Support\WizardCopy::text('solicitud.tipo_identificacion')" :valor="$solicitudTipoIdentificacion" :opciones="['cedula' => 'Cédula', 'ruc' => 'RUC', 'pasaporte' => 'Pasaporte']" :disabled="$camposBloqueados" /></div>
            <flux:input placeholder=" " wire:model="solicitudCedula" class:input="hub-field-number" field:data-wizard-copy="solicitud.identificacion" :label="\App\Support\WizardCopy::text('solicitud.identificacion')" x-bind:inputmode="$wire.solicitudTipoIdentificacion === 'pasaporte' ? 'text' : 'numeric'" x-bind:maxlength="$wire.solicitudTipoIdentificacion === 'cedula' ? 10 : ($wire.solicitudTipoIdentificacion === 'ruc' ? 13 : 20)" :disabled="$camposBloqueados" required />
        </div>
        <div class="hub-request-cell hub-request-cell--cargo" data-wizard-copy="solicitud.cargo"><x-gestionprestamosrecepciones::lov-popup :diferir="true" campo="solicitudCargo" :label="\App\Support\WizardCopy::text('solicitud.cargo')" :valor="$solicitudCargo" :opciones="$cargosCatalogo" placeholder="Selecciona un cargo" :disabled="$camposBloqueados" /></div>
        <div class="hub-request-cell hub-request-cell--institution" data-wizard-copy="solicitud.institucion"><x-gestionprestamosrecepciones::lov-popup :diferir="true" campo="solicitudInstitucion" :label="\App\Support\WizardCopy::text('solicitud.institucion')" :valor="$solicitudInstitucion" :opciones="$institucionesCatalogo" placeholder="Selecciona una institución" :disabled="$camposBloqueados" /></div>
        <div class="hub-request-cell hub-request-cell--group" data-wizard-copy="solicitud.grupo"><x-gestionprestamosrecepciones::lov-popup :diferir="true" campo="solicitudGrupo" :label="\App\Support\WizardCopy::text('solicitud.grupo')" :valor="$solicitudGrupo" :opciones="config('depositos.grupos_especimenes')" placeholder="Selecciona un grupo" :disabled="$camposBloqueados" /></div>
        <div class="hub-request-cell hub-request-cell--email" data-wizard-copy="solicitud.correo"><flux:input placeholder=" " wire:model="solicitudCorreo" type="email" :label="\App\Support\WizardCopy::text('solicitud.correo')" maxlength="250" :disabled="$camposBloqueados" required /></div>
        <div class="hub-request-cell hub-request-cell--project" data-wizard-copy="solicitud.proyecto">
            <flux:input placeholder=" " wire:model="solicitudProyecto" :label="\App\Support\WizardCopy::text('solicitud.proyecto')" maxlength="300" :disabled="$camposBloqueados" required />
        </div>
        <div class="hub-request-cell hub-request-cell--letter" data-wizard-copy="solicitud.oficio">
            <flux:input placeholder=" " wire:model="solicitudOficio" class:input="hub-field-number" :label="\App\Support\WizardCopy::text('solicitud.oficio')" maxlength="100" :disabled="$camposBloqueados" required />
        </div>
    </div>
    <flux:modal name="visualizar-pdf-solicitud" wire:model.self="mostrarVistaPdfSolicitud" class="hub-request-pdf-preview">
        <div class="hub-request-pdf-preview-content">
            <flux:heading size="lg">Solicitud de depósito · PDF completo</flux:heading>
            @if($mostrarVistaPdfSolicitud && $oficioCompleto && $pdfGenerado)
                <iframe class="hub-request-pdf-frame" title="PDF completo de la solicitud de depósito"
                    src="{{ route('depositos.solicitud.documento', ['id' => $solicitudId, 'original' => $solicitudFirmada ? null : 1, 'v' => $solicitudDocumentoVersion]) }}"></iframe>
            @elseif($mostrarVistaPdfSolicitud)
                <iframe class="hub-request-pdf-frame" name="vista-previa-solicitud" title="Vista previa completa de la solicitud de depósito"></iframe>
                <form hidden method="POST" action="{{ route('depositos.solicitud.vista-previa') }}" target="vista-previa-solicitud"
                    x-init="$nextTick(() => $el.submit())">
                    @csrf
                    @foreach([
                        'solicitud_nombre_permiso' => $solicitudNombrePermiso, 'solicitud_tipo_identificacion' => $solicitudTipoIdentificacion,
                        'solicitud_cedula' => $solicitudCedula, 'solicitud_cargo' => $solicitudCargo, 'solicitud_grupo' => $solicitudGrupo,
                        'solicitud_proyecto' => $solicitudProyecto, 'solicitud_institucion' => $solicitudInstitucion,
                        'solicitud_correo' => $solicitudCorreo, 'solicitud_oficio' => $solicitudOficio,
                    ] as $campo => $valor)
                        <input type="hidden" name="{{ $campo }}" value="{{ $valor }}">
                    @endforeach
                </form>
            @endif
        </div>
    </flux:modal>
    <div class="hub-request-document-actions flex justify-end gap-3"
        @if($solicitudFirmada && !$guardadoR2Confirmado) wire:poll.2s="confirmarSolicitudFirmada" @endif
        wire:key="estado-pdf-{{ $solicitudId }}-{{ $solicitudDocumentoVersion }}-{{ (int) $puedeFirmar }}">
        @if($solicitudFirmada)
            <button type="button" data-ver-documento-firmado class="mr-auto text-sm font-semibold text-science-blue underline focus-visible:outline-2" wire:click="visualizarPdfSolicitud" wire:loading.attr="disabled">Ver documento firmado</button>
        @elseif($puedeFirmar)
            {{-- Una edición local deja obsoleto el PDF hasta volver a generarlo. --}}
            <div class="flex w-full justify-end gap-3" wire:dirty.remove.flex wire:target="{{ implode(',', $this::CAMPOS_OFICIO) }}">
                <flux:button class="mr-auto" icon="document-magnifying-glass" wire:click="visualizarPdfSolicitud"
                    wire:loading.attr="disabled" wire:target="visualizarPdfSolicitud">Visualizar PDF</flux:button>
                <div wire:key="firma-solicitud-{{ $solicitudId }}-{{ $solicitudDocumentoVersion }}" x-data="hubDigitalFirmador({uploadUrl: @js(route('depositos.solicitud.firmar', ['id' => $solicitudId])), originalUrl: @js(route('depositos.solicitud.documento', ['id' => $solicitudId, 'original' => 1])), statusUrl: @js(route('depositos.solicitud.estado-firma', ['id' => $solicitudId])), documentId: @js($solicitudId), documentVersion: {{ $solicitudDocumentoVersion }}, originalPrepared: true, onSigned: () => $wire.confirmarSolicitudFirmada()})" x-on:keydown.escape.window="if (dialogo) cerrarDialogo()">
                    <button type="button" class="hub-request-primary cursor-pointer rounded border border-science-blue bg-science-blue px-4 py-3 text-sm font-semibold text-white disabled:cursor-wait disabled:opacity-50" x-ref="abrirFirma" x-on:click="abrirDialogo()" x-show="estado !== 'completado'" wire:loading.attr="disabled">Firmar PDF</button>
                    <flux:button x-show="estado === 'completado'" x-cloak class="hub-request-primary" variant="primary" icon-trailing="arrow-right"
                        wire:click="continuarDesdeSolicitud" wire:loading.attr="disabled" wire:target="continuarDesdeSolicitud">
                        Ir al paso 2 Trámite
                    </flux:button>
                    @include('gestionprestamosrecepciones::investigador.registro-solicitud-deposito.firma-oficio')
                </div>
            </div>
        @endif
        <div @if($puedeFirmar) wire:dirty wire:target="{{ implode(',', $this::CAMPOS_OFICIO) }}" style="display: none" @endif>
            <flux:button class="ml-auto hub-request-primary" variant="primary" icon-trailing="arrow-right"
                wire:click="{{ $solicitudFirmada ? 'continuarDesdeSolicitud' : 'generarPdfSolicitud' }}"
                :data-wizard-copy="$solicitudFirmada ? null : 'solicitud.generar_pdf'"
                wire:loading.attr="disabled" wire:target="generarPdfSolicitud,continuarDesdeSolicitud">
                {{ $solicitudFirmada ? 'Ir al paso 2 Trámite' : \App\Support\WizardCopy::text('solicitud.generar_pdf') }}
            </flux:button>
        </div>
    </div>
    @if($solicitudOficioAnteriorFirmado)
        <p class="text-right text-xs text-text-secondary">Existe una versión firmada anterior.
            <a href="{{ route('depositos.solicitud.documento', ['id' => $solicitudId]) }}" target="_blank" rel="noopener" class="text-science-blue underline" aria-label="PDF Firmado, versión anterior">Consultar PDF anterior</a>
        </p>
    @endif
    <flux:error name="solicitudFirmada" />
</div>
