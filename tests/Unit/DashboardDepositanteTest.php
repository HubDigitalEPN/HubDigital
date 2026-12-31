<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\EstadoSolicitudDeposito as Estado;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\SolicitudDepositoEloquentModel as Solicitud;
use Tests\InfrastructureTestCase;

uses(InfrastructureTestCase::class);

beforeEach(function () {
    // Solo se prueba el marcado. El nombre es la única lectura del usuario en esta vista.
    Auth::shouldReceive('user')->andReturn((object) ['name' => 'HERNAN TROYA']);
    Cache::store('array')->put('wizard-copy-overrides', []);
    $this->datos = [
        'borradorPendiente' => null, 'depositosRecientes' => collect(),
        'totalEnviadas' => 0, 'pendientesRevision' => 0, 'pausadasAsesoria' => 0,
        'requierenCorreccion' => 0, 'rechazadas' => 0, 'donacionesRealizadas' => 0,
        'individuos' => 0, 'morfoespecies' => 0, 'lotes' => 0, 'gruposTaxonomicos' => 0, 'provinciasOrigen' => 0,
    ];
});

test('el dashboard del depositante conserva el acceso al borrador sin graficar datos inexistentes', function () {
    $this->datos['borradorPendiente'] = (object) ['numero' => 'Borrador', 'paso_actual' => 0];
    $html = view('livewire.dashboard.depositante-panel', $this->datos)->render();

    expect($html)->toContain('Aún no tienes solicitudes enviadas.', 'Continuar borrador', 'Retomar borrador', 'Paso 1 de 7',
        route('prestamos.investigador.deposito.crear'), route('depositos.portal'), 'account-settings')
        ->not->toContain('class="dep-donut"', 'class="dep-material"', 'NaN', 'Nueva solicitud');
});

test('el dashboard del depositante representa estados excluyentes, material, filtros y enlace al movimiento', function () {
    $solicitud = new Solicitud(['id' => '00005', 'numero' => 'MEPN-INV-DEP-00005',
        'tipo_tramite' => 'Depósito', 'estado' => Estado::PendienteDeRevisionPorCuraduria->value]);
    $solicitud->created_at = '2026-10-13';
    $solicitud->setRelation('recepcionLote', null);

    $html = view('livewire.dashboard.depositante-panel', [
        ...$this->datos, 'totalEnviadas' => 7, 'pendientesRevision' => 2, 'pausadasAsesoria' => 1,
        'requierenCorreccion' => 1, 'rechazadas' => 1, 'donacionesRealizadas' => 2, 'individuos' => 12,
        'morfoespecies' => 1, 'lotes' => 1, 'gruposTaxonomicos' => 1, 'provinciasOrigen' => 1,
        'depositosRecientes' => collect([$solicitud]),
    ])->render();
    $doc = new DOMDocument;
    $doc->loadHTML('<meta charset="utf-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    $xpath = new DOMXPath($doc);
    $lista = 'prestamos.investigador.mis-depositos';
    foreach ([['estado' => 'por_revisar'], ['estado' => Estado::RetenidaParaAsesoriaCuratorial->value],
        ['estado' => 'rechazadas'], ['estado' => Estado::RequiereCorreccion->value], ['tipo' => 'Donación'], ['enProceso' => 1]] as $filtro) {
        expect($html)->toContain(route($lista, $filtro));
    }
    expect($html)->toContain('13/10/2026', '1 solicitud requiere corrección', 'Nueva solicitud',
        route('prestamos.investigador.deposito.detalle', $solicitud->id));
    $segmentos = $xpath->query('//*[@class="dep-donut"]//circle');
    expect($segmentos)->toHaveCount(5);
    foreach ([[2, 0], [1, -2], [1, -3], [2, -4], [1, -6]] as $i => [$n, $offset]) {
        expect($segmentos[$i]->getAttribute('stroke-dasharray'))->toBe($n.' '.(7 - $n))
            ->and($segmentos[$i]->getAttribute('stroke-dashoffset'))->toBe((string) $offset);
    }
    expect($xpath->query('//*[@class="dep-material"]//rect'))->toHaveCount(5)
        ->and($xpath->query('//*[@class="dep-material"]//rect')->item(0)->getAttribute('width'))->toBe('12')
        ->and($xpath->query('//*[@class="dep-totals"]/a[last()]/strong')->item(0)->textContent)->toBe('4');
});
