@php
    use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\EstadoSolicitudDeposito;
    use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\TipoTramite;
    use Modules\GestionPrestamosRecepciones\Presentation\Support\PasosWizardDeposito;

    $badgeVariant = fn(string $estado) => match($estado) {
        EstadoSolicitudDeposito::PendienteDeRevisionPorCuraduria->value => 'info',
        EstadoSolicitudDeposito::RetenidaParaAsesoriaCuratorial->value  => 'warning',
        EstadoSolicitudDeposito::Rechazada->value                       => 'danger',
        default                                                          => 'ghost',
    };

    $columnas = [
        'numero' => 'N.º de solicitud',
        'estado' => 'Estado',
        'tipo' => 'Tipo',
        'origen' => 'Origen',
        'grupo' => 'Grupo animal',
        'fecha' => 'Fecha',
        'acta' => 'Acta',
    ];

    $activeFilters = collect([$filtroTipo, $filtroEstado, $filtroDesde, $filtroHasta, $soloEnProceso])->filter()->count();
@endphp

<div class="hub-transactional-ui hub-depositos-ui hub-workspace space-y-5 p-4 sm:p-6">

    {{-- Encabezado --}}
    <header class="hub-page-header">
        <div>
            <p class="hub-page-kicker">Portal del depositante</p>
            <h1 class="mt-1 hub-page-title">Mis depósitos</h1>

        </div>
        <flux:button variant="primary" icon="plus" wire:navigate href="{{ route('prestamos.investigador.deposito.crear') }}" class="shrink-0 self-start sm:self-auto">
            {{ $borrador ? 'Continuar borrador' : 'Nueva solicitud' }}
        </flux:button>
    </header>

    @if($borrador)
        <section class="hub-table-shell p-4" aria-label="Borrador pendiente">
            <h2 class="font-semibold text-blue-navy">Tienes un borrador guardado</h2>
            <p class="mt-1 text-sm text-text-secondary">{{ $borrador->numero }} · Paso {{ PasosWizardDeposito::numeroVisible((int) $borrador->paso_actual) }} de {{ PasosWizardDeposito::total() }}. Puedes continuar desde el último paso guardado.</p>
            <a href="{{ route('prestamos.investigador.deposito.crear') }}" wire:navigate class="mt-2 inline-block font-semibold text-science-blue underline">Retomar borrador</a>
        </section>
    @endif

    {{-- Panel de filtros --}}
    <div class="hub-table-shell">

        {{-- Header del panel --}}
        <div class="flex items-center justify-between px-4 py-2.5 bg-bg-main border-b border-border">
            <div class="flex items-center gap-2">
                <flux:icon name="funnel" class="size-3.5 text-text-secondary" />
                <span class="text-xs font-semibold uppercase tracking-wide text-text-secondary">Filtros</span>
                @if($soloEnProceso)<span class="text-xs text-science-blue">En proceso</span>@endif
                @if($activeFilters > 0)
                    <span class="inline-flex items-center justify-center size-4 rounded-full bg-science-blue text-white text-[10px] font-bold leading-none">
                        {{ $activeFilters }}
                    </span>
                @endif
            </div>
            @if($hayFiltros)
                <button wire:click="limpiarFiltros" class="text-xs font-medium text-science-blue hover:underline transition-colors">
                    Limpiar todo
                </button>
            @endif
        </div>

        {{-- Filtros en horizontal --}}
        <div class="grid items-start gap-3 px-4 py-3 sm:grid-cols-2 xl:grid-cols-[9rem_minmax(13rem,1fr)_10rem_10rem]">

            {{-- Tipo --}}
            <flux:field>
                <flux:label class="text-xs">Tipo</flux:label>
                <flux:select wire:model.live="filtroTipo" class="w-full">
                    <flux:select.option value="">Todos</flux:select.option>
                    <flux:select.option value="{{ TipoTramite::Deposito->value }}">Depósito</flux:select.option>
                    <flux:select.option value="{{ TipoTramite::Donacion->value }}">Donación</flux:select.option>
                </flux:select>
            </flux:field>

            {{-- Estado --}}
            <flux:field>
                <flux:label class="text-xs">Estado</flux:label>
                <flux:select wire:model.live="filtroEstado" class="w-full">
                    <flux:select.option value="">Todos</flux:select.option>
                    <flux:select.option value="{{ EstadoSolicitudDeposito::PendienteDeRevisionPorCuraduria->value }}">Pendiente de Revisión</flux:select.option>
                    <flux:select.option value="por_revisar">Por revisar (todas)</flux:select.option>
                    <flux:select.option value="rechazadas">Rechazadas (todas)</flux:select.option>
                    <flux:select.option value="{{ EstadoSolicitudDeposito::PendienteDeRevisionDocumentalPrevia->value }}">Revisión documental previa</flux:select.option>
                    <flux:select.option value="{{ EstadoSolicitudDeposito::RetenidaParaAsesoriaCuratorial->value }}">Pausada para Asesoría</flux:select.option>
                    <flux:select.option value="{{ EstadoSolicitudDeposito::Rechazada->value }}">Rechazada</flux:select.option>
                    <flux:select.option value="{{ EstadoSolicitudDeposito::RequiereCorreccion->value }}">Requiere corrección</flux:select.option>
                    <flux:select.option value="{{ EstadoSolicitudDeposito::AprobadaDocumentalmente->value }}">Aprobada documentalmente</flux:select.option>
                    <flux:select.option value="{{ EstadoSolicitudDeposito::RechazoPermanente->value }}">Rechazo permanente</flux:select.option>
                    <flux:select.option value="{{ EstadoSolicitudDeposito::Devuelta->value }}">Devuelta</flux:select.option>
                </flux:select>
            </flux:field>

            {{-- Rango de fechas --}}
            <flux:field>
                <flux:label for="depositos-desde" class="text-xs">Desde</flux:label>
                <input
                    id="depositos-desde"
                    type="date"
                    wire:model.live="filtroDesde"
                    aria-invalid="{{ $errors->has('filtroDesde') ? 'true' : 'false' }}"
                    @if($errors->has('filtroDesde')) aria-describedby="depositos-desde-error" @endif
                    class="rounded-lg border bg-bg-main px-3 py-2 text-sm text-text-primary transition-colors focus:outline-none focus:ring-1
                        {{ $filtroDesde ? 'border-science-blue ring-1 ring-science-blue' : 'border-border' }}"
                />
                <flux:error name="filtroDesde" id="depositos-desde-error" />
            </flux:field>

            <flux:field>
                <flux:label for="depositos-hasta" class="text-xs">Hasta</flux:label>
                <input
                    id="depositos-hasta"
                    type="date"
                    wire:model.live="filtroHasta"
                    aria-invalid="{{ $errors->has('filtroHasta') ? 'true' : 'false' }}"
                    @if($errors->has('filtroHasta')) aria-describedby="depositos-hasta-error" @endif
                    class="rounded-lg border bg-bg-main px-3 py-2 text-sm text-text-primary transition-colors focus:outline-none focus:ring-1
                        {{ $filtroHasta ? 'border-science-blue ring-1 ring-science-blue' : 'border-border' }}"
                />
                <flux:error name="filtroHasta" id="depositos-hasta-error" />
            </flux:field>

        </div>
    </div>

    @if($depositos->isEmpty())

        <div class="hub-compact-empty rounded-xl border border-border bg-surface shadow-sm">
            @if($hayFiltros)
                <flux:icon name="funnel" class="size-7 text-warning/60" />
                <div>
                    <flux:heading size="lg" level="2">Sin resultados</flux:heading>
                    <flux:text class="text-text-secondary mt-1 text-sm max-w-xs">
                        No hay solicitudes que coincidan con los filtros aplicados.
                    </flux:text>
                </div>
                <button wire:click="limpiarFiltros" class="flex items-center gap-1.5 text-sm text-science-blue hover:text-science-blue/70 transition-colors cursor-pointer">
                    <flux:icon name="x-mark" class="size-4" />
                    Limpiar filtros
                </button>
            @else
                <flux:icon name="archive-box" class="size-7 text-science-blue/50" />
                <div>
                    <flux:heading size="lg" level="2">Aún no tienes solicitudes de depósito</flux:heading>

                </div>
                <flux:button variant="filled" icon="plus" wire:navigate href="{{ route('prestamos.investigador.deposito.crear') }}">
                    Nueva solicitud de depósito
                </flux:button>
            @endif
        </div>

    @else

        {{-- Alerta retenidas --}}
        @if($activas->where('estado', EstadoSolicitudDeposito::RetenidaParaAsesoriaCuratorial->value)->isNotEmpty())
            <flux:callout data-hub-feedback="warning" variant="warning" icon="pause-circle">
                <flux:heading>{{ $activas->where('estado', EstadoSolicitudDeposito::RetenidaParaAsesoriaCuratorial->value)->count() }} solicitud(es) retenida(s) para Asesoría Curatorial</flux:heading>

            </flux:callout>
        @endif

        @foreach(['en-curso' => ['En curso', $activas], 'historial' => ['Historial', $historial]] as $seccion => [$titulo, $filas])
            @continue($filas->isEmpty())
            <div wire:key="mis-depositos-{{ $seccion }}" class="min-w-0 space-y-2">
                <h2 class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-text-secondary">
                    <span aria-hidden="true" @class(['size-2 rounded-full', 'bg-science-blue' => $seccion === 'en-curso', 'bg-border' => $seccion === 'historial'])></span>
                    {{ $titulo }} &nbsp;·&nbsp; {{ $filas->count() }}
                </h2>
                <x-grid-frame :label="'Mis depósitos · '.$titulo" :client="true" data-grid-resizable data-mis-depositos="{{ $seccion }}">
                    <table class="hub-ig-movable">
                        <thead>
                            <tr>
                                <th scope="col" data-grid-action data-grid-fixed="56" data-grid-label="Acciones">
                                    <span class="sr-only">Acciones</span>
                                </th>
                                @foreach($columnas as $campo => $etiqueta)
                                    <th scope="col" data-grid-field="{{ $campo }}">
                                        {{ $etiqueta }}
                                        <x-grid-resize :field="$campo" :label="$etiqueta" />
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($filas as $deposito)
                                @include('gestionprestamosrecepciones::investigador.mis-depositos._fila', ['recepcion' => $recepciones->get($deposito->id)])
                            @endforeach
                        </tbody>
                    </table>
                </x-grid-frame>
            </div>
        @endforeach

    @endif

</div>
