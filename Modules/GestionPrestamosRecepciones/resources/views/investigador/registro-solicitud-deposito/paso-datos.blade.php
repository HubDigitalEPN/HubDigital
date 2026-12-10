@php $soloEdicionDeTextos = $soloEdicionDeTextos ?? false; @endphp
<div class="space-y-3">
    <h2 class="text-sm font-semibold text-blue-navy">Datos de la solicitud</h2>

    <div class="overflow-hidden rounded-xl border border-science-blue/25 bg-surface shadow-sm">
        <div class="border-b border-science-blue/20 bg-science-blue/5 px-3 py-2">
            <p class="text-sm font-semibold text-blue-navy">Solicitante</p>

        </div>
        <dl class="grid gap-px bg-border sm:grid-cols-3">
            <div class="bg-white p-2.5">
                <dt class="flex items-center gap-1 text-xs font-semibold text-text-secondary">Nombre

                </dt>
                @unless($soloEdicionDeTextos)
                    <dd class="text-sm text-text-primary">{{ $solicitudNombrePermiso }}</dd>
                @endunless
            </div>
            <div @class(['relative bg-white p-2.5', 'border border-error' => !$soloEdicionDeTextos && trim($cargoConsultor) === ''])>
                @if(!$soloEdicionDeTextos && trim($cargoConsultor) === '')<span class="absolute right-2.5 top-2.5 size-2 rounded-full bg-error" aria-label="Cargo faltante"></span>@endif
                <dt class="flex items-center gap-1 text-xs font-semibold text-text-secondary">Cargo

                </dt>
                @unless($soloEdicionDeTextos)
                    <dd @class(['text-sm', 'italic text-error' => trim($cargoConsultor) === '', 'text-text-primary' => trim($cargoConsultor) !== ''])>{{ trim($cargoConsultor) === '' ? 'Falta ingresar' : $cargoConsultor }}</dd>
                    <button type="button" wire:click="abrirEditorManual('Cargo')" class="mt-1 flex cursor-pointer items-center gap-1 text-xs text-science-blue after:absolute after:inset-0"><flux:icon name="pencil-square" class="size-3" />{{ trim($cargoConsultor) === '' ? 'Ingresar manualmente' : 'Editar' }}</button>
                @endunless
            </div>
            <div @class(['relative bg-white p-2.5', 'border border-error' => !$soloEdicionDeTextos && trim($institucionConsultor) === ''])>
                @if(!$soloEdicionDeTextos && trim($institucionConsultor) === '')<span class="absolute right-2.5 top-2.5 size-2 rounded-full bg-error" aria-label="Institución faltante"></span>@endif
                <dt class="flex items-center gap-1 text-xs font-semibold text-text-secondary">Institución

                </dt>
                @unless($soloEdicionDeTextos)
                    <dd @class(['text-sm', 'italic text-error' => trim($institucionConsultor) === '', 'text-text-primary' => trim($institucionConsultor) !== ''])>{{ trim($institucionConsultor) === '' ? 'Falta ingresar' : $institucionConsultor }}</dd>
                    <button type="button" wire:click="abrirEditorManual('Institución')" class="mt-1 flex cursor-pointer items-center gap-1 text-xs text-science-blue after:absolute after:inset-0"><flux:icon name="pencil-square" class="size-3" />{{ trim($institucionConsultor) === '' ? 'Ingresar manualmente' : 'Editar' }}</button>
                @endunless
            </div>
        </dl>
    </div>
    @unless($soloEdicionDeTextos)
    <flux:error name="perfilConsultor" />

    {{-- Aviso cuando la extracción automática no pudo completarse --}}
    @if($advertenciaExtraccion === 'error_modelo')
        <div>
            <p data-hub-feedback="warning">No se pudieron recuperar los datos automáticamente.</p>
            <flux:button size="sm" variant="primary" icon="pencil-square" href="#datos-manuales" class="mt-3">
                Completar datos manualmente
            </flux:button>
        </div>
    @elseif($advertenciaExtraccion === 'error_cola')
        <div>
            <p data-hub-feedback="warning">No se pudieron recuperar los datos automáticamente.</p>
            <flux:button size="sm" variant="primary" icon="pencil-square" href="#datos-manuales" class="mt-3">
                Completar datos manualmente
            </flux:button>
        </div>
    @endif

    {{-- Estado documental --}}
    @if($estadoDocumental === 'Requiere Corrección')
        <flux:callout data-hub-feedback="warning" variant="warning" icon="exclamation-triangle">
            <flux:heading>Documentación requiere corrección</flux:heading>
            <flux:text>El Permiso de Movilización es obligatorio para la provincia de <strong>{{ $provincia }}</strong> pero no fue adjuntado. Regresa al paso anterior para cargarlo.</flux:text>
        </flux:callout>
    @endif
    @endunless

    <div id="datos-manuales" class="space-y-3 scroll-mt-6">
        <h3 class="text-sm font-semibold text-blue-navy">Material</h3>
        <p class="text-sm text-text-secondary">Declara las cantidades de individuos, morfoespecies y lotes que entregarás. Los totales de los permisos pueden incluir otros grupos y no se copian como cantidades del depósito.</p>
        @php
            $fuentesPorCampo = [
                'N.º Permiso Recolección' => 'Copia de la autorización de recolección (MAE)',
                'N.º Permiso Movilización' => 'Copia del permiso de movilización',
                'N.º Investigación' => 'Documento de procedencia de los especimenes',
                'Grupo Animal' => $tipoTramite === 'Donación'
                    ? 'Formato solicitud donación'
                    : (filled($solicitudGrupo ?? null) ? 'Solicitud de depósito' : 'Copia del permiso de movilización'),
                'Provincia' => 'Copia del permiso de movilización',
                'Administración Política' => 'Documento de procedencia de los especimenes',
                'Localidad' => 'Copia del permiso de movilización',
                'Origen Donación' => 'Carta de cesión de derechos / origen lícito',
                'N.º Individuos' => null,
                'N.º Morfoespecies' => null,
                'N.º Lotes' => null,
            ];

            $tooltipsPorCampo = [
                'N.º Permiso Recolección'  => 'Número del permiso emitido por el Ministerio del Ambiente y Agua (MAE/MAATE) que autoriza la recolección de los especímenes en campo.',
                'N.º Permiso Movilización' => 'Número de la guía de movilización emitida por el MAE que autoriza el traslado de los especímenes desde su lugar de recolección.',
                'N.º Investigación'        => 'Número o código del proyecto de investigación bajo el cual se obtuvieron los especímenes en el país de origen. Puede ser una referencia institucional, gubernamental o de la colección foránea.',
                'Grupo Animal'             => $tipoTramite === 'Depósito' && filled($solicitudGrupo ?? null)
                    ? 'Es el grupo de especímenes seleccionado en el paso Solicitud.'
                    : 'Referencia taxonómica del grupo de especímenes que se deposita. Puede indicarse a nivel de Familia, Género o Especie.',
                'Provincia'                => 'Provincia del Ecuador donde se realizó la recolección de los especímenes.',
                'Administración Política'  => 'División político-administrativa del lugar de recolección en el país de origen. Puede ser una provincia, departamento, estado u otra unidad administrativa equivalente.',
                'Localidad'                => 'Nombre específico del lugar donde se recolectaron los especímenes (ciudad, área natural, reserva, parroquia, etc.).',
                'Origen Donación'          => 'Descripción del origen de los especímenes que serán donados, confirmando la legalidad de su obtención.',
                'N.º Individuos'           => 'Número total de especímenes individuales incluidos en esta solicitud.',
                'N.º Morfoespecies'        => 'Número de morfoespecies distintas (grupos morfológicamente diferenciables) presentes en la colección.',
                'N.º Lotes'                => 'Número de lotes en que se agrupan los especímenes para su organización y registro en la colección.',
            ];

            $camposParaMostrar = array_keys($soloEdicionDeTextos ? $tooltipsPorCampo : $datosExtraidos);
        @endphp

        <div class="grid gap-2 sm:grid-cols-2 md:grid-cols-3">
            @foreach($camposParaMostrar as $campo)
                @php
                    $esFaltante = !$soloEdicionDeTextos && in_array($campo, $datosFaltantes);
                    $valor = $soloEdicionDeTextos ? null : ($datosExtraidos[$campo] ?? null);
                    $fuente = $fuentesPorCampo[$campo] ?? null;
                    $esManual = !$soloEdicionDeTextos && in_array($campo, $datosIngresadosManualmente);
                    $esGrupoDeSolicitud = $campo === 'Grupo Animal' && $tipoTramite === 'Depósito' && filled($solicitudGrupo ?? null);
                @endphp

                <x-gestionprestamosrecepciones::sum-cell
                    :campo="$campo"
                    :valor="$valor"
                    :fuente="$fuente"
                    :faltante="$esFaltante"
                    :manual="$esManual && !$esFaltante && !$esGrupoDeSolicitud"
                    :solo-edicion-de-textos="$soloEdicionDeTextos"
                    :ayuda="$tooltipsPorCampo[$campo] ?? null"
                >
                    @unless($soloEdicionDeTextos || $esGrupoDeSolicitud)
                    @if($campo === 'Localidad' && $finalidadActividad !== '')
                        <button type="button" wire:click="volverAPasoCompletado(3)" class="mt-2 cursor-pointer text-xs text-science-blue after:absolute after:inset-0">Cambiar en Origen</button>
                    @elseif($esFaltante)
                        <button
                            type="button" wire:click="abrirEditorManual('{{ $campo }}')"
                            class="mt-2 flex items-center gap-1 text-xs font-medium text-science-blue hover:text-science-blue/70 transition-colors cursor-pointer after:absolute after:inset-0"
                        >
                            <flux:icon name="pencil-square" class="size-3" />
                            Ingresar manualmente
                        </button>
                    @else
                        <button
                            type="button" wire:click="abrirEditorManual('{{ $campo }}')"
                            class="mt-2 flex items-center gap-1 text-xs text-text-secondary hover:text-text-primary transition-colors cursor-pointer after:absolute after:inset-0"
                        >
                            <flux:icon name="pencil-square" class="size-3" />
                            Editar
                        </button>
                    @endif
                    @endunless
                </x-gestionprestamosrecepciones::sum-cell>
            @endforeach
        </div>
    </div>

    @unless($soloEdicionDeTextos)
    <flux:modal name="editar-dato-deposito" class="w-full max-w-md" aria-labelledby="titulo-editor-dato-deposito">
        @if($campoEditorManual !== '')
            <div class="space-y-4">
                <div>
                    <flux:heading size="lg" level="2" id="titulo-editor-dato-deposito">{{ $campoEditorManual }}</flux:heading>

                </div>
                <div>
                    @if($campoEditorManual === 'Cargo')
                        <x-gestionprestamosrecepciones::lov-popup campo="valorEditorManual" label="Cargo" :valor="$valorEditorManual" :opciones="$cargosCatalogo" :contexto="$campoEditorManual" placeholder="Selecciona un cargo" />
                    @elseif($campoEditorManual === 'Institución')
                        <x-gestionprestamosrecepciones::lov-popup campo="valorEditorManual" label="Institución" :valor="$valorEditorManual" :opciones="$institucionesCatalogo" :contexto="$campoEditorManual" placeholder="Selecciona una institución" />
                    @elseif($campoEditorManual === 'Grupo Animal')
                        <x-gestionprestamosrecepciones::lov-popup campo="valorEditorManual" label="Grupo Animal" :valor="$valorEditorManual" :opciones="array_column($catalogoGrupos, 'nombre')" :contexto="$campoEditorManual" placeholder="Selecciona un grupo" />
                    @elseif($campoEditorManual === 'Provincia')
                        <x-gestionprestamosrecepciones::lov-popup campo="valorEditorManual" label="Provincia" :valor="$valorEditorManual" :opciones="array_column($provinciasCatalogo, 'nombre')" :contexto="$campoEditorManual" placeholder="Selecciona una provincia" />
                    @elseif($campoEditorManual === 'Localidad')
                        <x-gestionprestamosrecepciones::lov-popup campo="valorEditorManual" label="Localidad (opcional)" :valor="$valorEditorManual"
                            :opciones="['' => 'Sin localidad (opcional)'] + $localidadesCatalogo" :required="false"
                            :contexto="$provincia" busqueda-remota="buscarLocalidadesDatoLov" placeholder="Selecciona una localidad" />
                    @else
                        <flux:input wire:model="valorEditorManual" :label="$campoEditorManual" :type="in_array($campoEditorManual, ['N.º Individuos', 'N.º Morfoespecies', 'N.º Lotes']) ? 'number' : 'text'" :min="in_array($campoEditorManual, ['N.º Individuos', 'N.º Morfoespecies', 'N.º Lotes']) ? 1 : null" :max="in_array($campoEditorManual, ['N.º Individuos', 'N.º Morfoespecies', 'N.º Lotes']) ? \Modules\GestionPrestamosRecepciones\Domain\Services\ReglaCantidadesMaterial::MAXIMO : null" :step="in_array($campoEditorManual, ['N.º Individuos', 'N.º Morfoespecies', 'N.º Lotes']) ? 1 : null" placeholder="Ingresa el dato" autofocus />
                    @endif
                </div>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                    <flux:button variant="primary" wire:click="guardarEditorManual" wire:loading.attr="disabled" wire:target="guardarEditorManual">Guardar</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
    @endunless

</div>
