@php
    use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\EstadoSolicitudDeposito as Estado;
    use Modules\GestionPrestamosRecepciones\Presentation\Support\PasosWizardDeposito;

    $lista = 'prestamos.investigador.mis-depositos';
    $crear = route('prestamos.investigador.deposito.crear');
    $enProceso = $pendientesRevision + $pausadasAsesoria + $requierenCorreccion;
    // La consulta del panel excluye borradores. Aprobada y devuelta son los dos estados restantes.
    $estados = [
        ['Por revisar', $pendientesRevision, 'revision', 'por_revisar'],
        ['En asesoría', $pausadasAsesoria, 'asesoria', Estado::RetenidaParaAsesoriaCuratorial->value],
        ['Por corregir', $requierenCorreccion, 'correccion', Estado::RequiereCorreccion->value],
        ['Aprobadas o devueltas', $totalEnviadas - $enProceso - $rechazadas, 'aprobada', null],
        ['Rechazadas', $rechazadas, 'rechazo', 'rechazadas'],
    ];
    $material = [
        'Individuos' => $individuos,
        'Morfoespecies' => $morfoespecies,
        'Lotes' => $lotes,
        'Grupos taxonómicos' => $gruposTaxonomicos,
        'Provincias de origen' => $provinciasOrigen,
    ];
    $pasoEje = max(1, (int) ceil(max($material) / 4));
    $numero = static fn (int $n): string => number_format($n, 0, ',', '.');
    $acumulado = 0;
@endphp

<div class="hub-transactional-ui hub-workspace hub-depositor-home">
    <link rel="stylesheet" href="{{ asset('css/dashboard-depositante.css') }}?v={{ filemtime(public_path('css/dashboard-depositante.css')) }}">
    <x-banner-activar-rol />

    <header class="dep-title">
        <div>
            <h1>{{ \App\Support\WizardCopy::text('portal.titulo_depositante') }}</h1>
            <p>Depósitos de material biológico · Bienvenido, {{ auth()->user()->name }}</p>
        </div>
        <nav aria-label="Accesos principales">
            <a href="{{ route($lista) }}" wire:navigate><flux:icon name="archive-box" />Mis depósitos</a>
            <a href="{{ route('depositos.portal') }}"><flux:icon name="book-open" />Guía de depósitos</a>
            <button type="button" x-on:click="$flux.modal('account-settings').show()"><flux:icon name="cog-6-tooth" />Configuración</button>
            <a class="dep-primary" href="{{ $crear }}" wire:navigate><flux:icon name="plus" />{{ $borradorPendiente ? 'Continuar borrador' : 'Nueva solicitud' }}</a>
        </nav>
    </header>

    <nav aria-label="Historial" class="dep-totals">
        <a href="{{ route($lista) }}" wire:navigate><strong>{{ $numero($totalEnviadas) }}</strong>Enviadas</a>
        <a href="{{ route($lista, ['estado' => 'por_revisar']) }}" wire:navigate><strong>{{ $numero($pendientesRevision) }}</strong>Por revisar</a>
        <a href="{{ route($lista, ['estado' => Estado::RetenidaParaAsesoriaCuratorial->value]) }}" wire:navigate><strong>{{ $numero($pausadasAsesoria) }}</strong>En asesoría</a>
        <a href="{{ route($lista, ['estado' => 'rechazadas']) }}" wire:navigate><strong>{{ $numero($rechazadas) }}</strong>Rechazadas</a>
        <a href="{{ route($lista, ['tipo' => 'Donación']) }}" wire:navigate><strong>{{ $numero($donacionesRealizadas) }}</strong>Donaciones</a>
        <a href="{{ route($lista, ['enProceso' => 1]) }}" wire:navigate><strong>{{ $numero($enProceso) }}</strong>En proceso</a>
    </nav>

    @if($borradorPendiente || $requierenCorreccion > 0)
        <div class="dep-pending">
            @if($borradorPendiente)
                <a href="{{ $crear }}" wire:navigate>
                    <flux:icon name="pencil-square" />
                    <span><strong>Retomar borrador</strong> · {{ $borradorPendiente->numero }} · Paso {{ PasosWizardDeposito::numeroVisible($borradorPendiente->paso_actual) }} de {{ PasosWizardDeposito::total() }}</span>
                    <flux:icon name="chevron-right" />
                </a>
            @endif
            @if($requierenCorreccion > 0)
                <a href="{{ route($lista, ['estado' => Estado::RequiereCorreccion->value]) }}" wire:navigate>
                    <flux:icon name="exclamation-triangle" />
                    <strong>{{ $requierenCorreccion }} {{ $requierenCorreccion === 1 ? 'solicitud requiere' : 'solicitudes requieren' }} corrección</strong>
                    <flux:icon name="chevron-right" />
                </a>
            @endif
        </div>
    @endif

    <div class="dep-charts">
        <section class="dep-region" aria-labelledby="mis-solicitudes-title">
            <header>
                <h2 id="mis-solicitudes-title"><flux:icon name="chart-pie" />Mis solicitudes</h2>
                <a href="{{ route($lista) }}" wire:navigate>Ver todas <flux:icon name="chevron-right" /></a>
            </header>
            @if($totalEnviadas)
                <div class="dep-distribution">
                    <div class="dep-donut" aria-hidden="true">
                        <svg viewBox="0 0 112 112" focusable="false">
                            @foreach($estados as [$etiqueta, $cantidad, $color])
                                @if($cantidad > 0)
                                    <circle class="dep-{{ $color }}" cx="56" cy="56" r="45" pathLength="{{ $totalEnviadas }}"
                                        stroke-dasharray="{{ $cantidad }} {{ $totalEnviadas - $cantidad }}" stroke-dashoffset="{{ -$acumulado }}" />
                                    @php $acumulado += $cantidad; @endphp
                                @endif
                            @endforeach
                        </svg>
                        <div><strong>{{ $numero($totalEnviadas) }}</strong>{{ $totalEnviadas === 1 ? 'Solicitud' : 'Solicitudes' }}</div>
                    </div>
                    <table class="dep-legend">
                        <caption class="sr-only">Solicitudes por estado, cantidad y porcentaje</caption>
                        <tbody>
                            @foreach($estados as [$etiqueta, $cantidad, $color, $filtro])
                                <tr class="dep-{{ $color }}">
                                    <th scope="row">
                                        @if($filtro)
                                            <a href="{{ route($lista, ['estado' => $filtro]) }}" wire:navigate>{{ $etiqueta }}</a>
                                        @else
                                            {{ $etiqueta }}
                                        @endif
                                    </th>
                                    <td>{{ $numero($cantidad) }}</td>
                                    <td>{{ str_replace('.', ',', (string) round(100 * $cantidad / $totalEnviadas, 1)) }} %</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="dep-empty">Aún no tienes solicitudes enviadas.</p>
            @endif
        </section>

        <section class="dep-region" aria-labelledby="aporte-title">
            <header><h2 id="aporte-title"><flux:icon name="chart-bar" />Material de tus solicitudes</h2></header>
            @if($totalEnviadas)
                <div class="dep-material">
                    @foreach($material as $etiqueta => $valor)
                        <a href="{{ route($lista) }}" wire:navigate>
                            <span>{{ $etiqueta }}</span>
                            <svg viewBox="0 0 {{ 4 * $pasoEje }} 20" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                                <rect y="5" width="{{ $valor }}" height="10" />
                            </svg>
                            <strong>{{ $numero($valor) }}</strong>
                        </a>
                    @endforeach
                    <div class="dep-axis" aria-hidden="true">
                        @for($i = 0; $i <= 4; $i++)
                            <span>{{ $numero($i * $pasoEje) }}</span>
                        @endfor
                    </div>
                </div>
            @else
                <p class="dep-empty">Tu colección empieza aquí.</p>
            @endif
        </section>
    </div>

    <section class="dep-region dep-report" aria-labelledby="movimientos-title">
        <header>
            <h2 id="movimientos-title"><flux:icon name="clock" />Últimos movimientos</h2>
            <a href="{{ route($lista) }}" wire:navigate>Ir a mis depósitos <flux:icon name="chevron-right" /></a>
        </header>
        @if($depositosRecientes->isNotEmpty())
            <table>
                <thead>
                    <tr><th scope="col">Solicitud</th><th scope="col">Tipo</th><th scope="col">Estado</th><th scope="col">Fecha</th></tr>
                </thead>
                <tbody>
                    @foreach($depositosRecientes as $deposito)
                        @php
                            $tono = match ($deposito->estado) {
                                Estado::PendienteDeRevisionPorCuraduria->value, Estado::PendienteDeRevisionDocumentalPrevia->value => 'revision',
                                Estado::RetenidaParaAsesoriaCuratorial->value => 'asesoria',
                                Estado::RequiereCorreccion->value => 'correccion',
                                Estado::Rechazada->value, Estado::RechazoPermanente->value => 'rechazo',
                                default => 'aprobada',
                            };
                        @endphp
                        <tr>
                            <th scope="row"><a href="{{ route('prestamos.investigador.deposito.detalle', $deposito->id) }}" wire:navigate>{{ $deposito->numero }}</a></th>
                            <td>{{ $deposito->tipo_tramite }}</td>
                            <td class="dep-status dep-{{ $tono }}">{{ $deposito->estadoPresentacion() }}</td>
                            <td><time datetime="{{ $deposito->created_at?->toDateString() }}">{{ $deposito->created_at?->format('d/m/Y') }}</time><flux:icon name="chevron-right" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <p class="dep-empty">Cuando envíes tu primer expediente, podrás seguirlo aquí.</p>
        @endif
    </section>
</div>
