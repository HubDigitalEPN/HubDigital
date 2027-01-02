<section class="space-y-4" aria-labelledby="registro-biologico-nativo">
    <div>
        <flux:heading id="registro-biologico-nativo" size="lg" level="2">Subir datos · Especímenes y lotes</flux:heading>

    </div>
    <flux:button wire:click="descargarPlantillaMatriz" wire:loading.attr="disabled" icon="arrow-down-tray">Descargar plantilla Excel</flux:button>
    <flux:field class="space-y-2">
        @php $rotuloMatriz = 'Tabla Darwin Core (.xlsx)'; @endphp
        <flux:label id="matriz-dwc-etiqueta" for="matriz-dwc" data-wizard-copy="literal:{{ $rotuloMatriz }}">{{ $rotuloMatriz }}</flux:label>
        <x-gestionprestamosrecepciones::dropzone-matriz
            propiedad="archivoMatriz"
            :cargado="$matrizId !== null"
            :archivo-nombre="$archivoMatrizNombre ?? null"
            :error="$errorMatriz ?? null"
            :solo-edicion-de-textos="$soloEdicionDeTextos ?? false" />
    </flux:field>
    @if($matrizId)
        @php
            $tecnicos = $manuales = $porCorregir = 0;
            foreach ($estadosRegistros as $resultado) {
                if (($resultado['advertencias'] ?? []) !== [] || in_array($resultado['estado'], ['Pendiente', 'No Verificado'], true)) {
                    $porCorregir++;
                } elseif ($resultado['estado'] === 'Validación Manual por Curaduría') {
                    $manuales++;
                } elseif (in_array($resultado['estado'], ['Validado Técnicamente', 'Corregido por Sugerencia'], true)) {
                    $tecnicos++;
                }
            }
            $revisados = $tecnicos + $manuales + $porCorregir;
            $completa = $revisados > 0 && $revisados === $totalRegistros;
            $rechazado = filled($errorMatriz ?? '');
        @endphp
        <div class="min-w-0 rounded-lg border border-border bg-surface p-4" data-informe-matriz>
            <div role="status" aria-live="polite">
                <h3 class="font-semibold text-blue-navy">
                    @if($rechazado) Matriz guardada anteriormente
                    @elseif(!$completa) Validación automática en curso
                    @elseif($porCorregir) Validación automática completa con observaciones
                    @else Validación automática completa
                    @endif
                </h3>
                <p class="mt-1 text-sm break-words">{{ $archivoMatrizNombre ?: 'Matriz guardada' }} · {{ $revisados }} de {{ $totalRegistros }} registros revisados</p>
                @if(!$rechazado && ($matrizSinCambios ?? false))
                    <p class="mt-2 text-sm font-medium text-science-blue">Este contenido ya estaba guardado. Se conservaron los registros y sus validaciones sin agregar copias.</p>
                @endif
                @if($completa && !$rechazado && ($fuenteMatriz ?? '') === 'excel')
                    <p class="mt-2 text-sm text-text-secondary">Se revisaron las columnas, los campos obligatorios y los formatos de cada fila. No se encontraron duplicados en la matriz.</p>
                @endif
                <dl class="mt-3 grid grid-cols-1 gap-2 text-sm sm:grid-cols-3">
                    @foreach(['Con validación técnica' => $tecnicos, 'Para revisión de curaduría' => $manuales, 'Por corregir' => $porCorregir] as $titulo => $cantidad)
                        <div class="flex items-center justify-between gap-2 rounded-md bg-slate-50 px-3 py-2">
                            <dt>{{ $titulo }}</dt>
                            <dd @class(['text-lg font-semibold tabular-nums', 'text-error' => $titulo === 'Por corregir' && $cantidad > 0])>{{ $cantidad }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
            @if($camposDwCRecomendadosFaltantes !== [])
                <p class="mt-3 text-sm text-text-secondary">Faltan los campos recomendados {{ implode(', ', $camposDwCRecomendadosFaltantes) }}. Puedes continuar sin ellos.</p>
            @endif
            <details class="mt-3" @if($porCorregir || $manuales) open @endif>
                <summary class="cursor-pointer font-semibold text-science-blue">Ver resultado de la validación por registro</summary>
                <div class="mt-3 max-h-96 space-y-2 overflow-y-auto">
                    @foreach($estadosRegistros as $idRegistro => $registro)
                        <div class="space-y-1 rounded-md border border-border p-3 text-sm break-words" wire:key="matriz-estado-{{ $idRegistro }}">
                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                <p>
                                    @if(isset($registro['filaExcel']))Fila {{ $registro['filaExcel'] }} · @endif
                                    @if(filled($registro['catalogoId'] ?? null))<strong>{{ $registro['catalogoId'] }}</strong> · @endif
                                    <em>{{ $registro['especieCorregida'] ?: $registro['especieIngresada'] }}</em>
                                    @if(filled($registro['individuos'] ?? null)) · {{ $registro['individuos'] }} {{ (string) $registro['individuos'] === '1' ? 'individuo' : 'individuos' }}@endif
                                </p>
                                <p class="font-semibold text-blue-navy">{{ $registro['estado'] }}</p>
                            </div>
                            <p class="text-text-secondary">
                                @if($registro['estado'] === 'Validación Manual por Curaduría')
                                    @if(($registro['motivoJustificacion'] ?? '') === \Modules\GestionPrestamosRecepciones\Domain\Entities\RegistroEspecimen::MOTIVO_REVISION_IDENTIFICACION_PARCIAL && in_array(mb_strtolower($registro['rango'] ?? ''), ['genus', 'género', 'genero'], true))
                                        La identificación llega hasta el género. Curaduría revisará el registro sin exigir una especie para continuar.
                                    @else
                                        {{ ($registro['motivoJustificacion'] ?? '') ?: 'Curaduría revisará la identificación taxonómica.' }}
                                    @endif
                                @elseif($registro['estado'] === 'Corregido por Sugerencia')
                                    Se aceptó la corrección del nombre original <em>{{ $registro['especieIngresada'] }}</em>.
                                @elseif($registro['estado'] === 'Validado Técnicamente')
                                    {{ ($tipoTramite ?? '') === 'Donación' ? 'La donación no requiere cotejo automático del nombre científico.' : 'Se completó la revisión técnica de la identificación taxonómica.' }}
                                @else
                                    Revisa el nombre científico. Elige una sugerencia disponible o conserva el original para que lo revise curaduría.
                                @endif
                            </p>
                            @if(!empty($registro['ajustes']))<p>Se normalizaron los valores de {{ implode(', ', $registro['ajustes']) }}.</p>@endif
                            @foreach($registro['advertencias'] ?? [] as $advertencia)<p class="text-error">{{ $advertencia['campo'] ?? '' }}: {{ $advertencia['mensaje'] ?? $advertencia['original'] ?? 'Revisa este valor en el Excel.' }}</p>@endforeach
                            @if(in_array($registro['estado'], ['Pendiente', 'No Verificado'], true))
                                @foreach($registro['especiesSugeridas'] ?? [] as $sugerencia)<flux:button size="sm" :wire:click="'aceptarSugerencia('.\Illuminate\Support\Js::from($idRegistro).', '.\Illuminate\Support\Js::from($sugerencia).')'">Usar {{ $sugerencia }}</flux:button>@endforeach
                                <flux:button size="sm" :wire:click="'mantenerNombreOriginal('.\Illuminate\Support\Js::from($idRegistro).')'">Conservar nombre original para revisión curatorial</flux:button>
                            @endif
                        </div>
                    @endforeach
                </div>
            </details>
        </div>
    @endif
</section>
