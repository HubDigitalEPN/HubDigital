<?php

declare(strict_types=1);

use Illuminate\Support\ViewErrorBag;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\EstadoSolicitudDeposito as Estado;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\RecepcionLoteEloquentModel as Recepcion;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\SolicitudDepositoEloquentModel as Solicitud;
use Tests\InfrastructureTestCase;

uses(InfrastructureTestCase::class);

test('mis depósitos mantiene las acciones de cada solicitud en la primera celda de su grilla', function (): void {
    // Solo se renderiza Blade. No se crean cuentas ni se persisten solicitudes.
    $solicitud = function (string $numero, Estado $estado, ?Recepcion $recepcion = null): Solicitud {
        $fila = new Solicitud(['numero' => $numero, 'id' => $numero, 'estado' => $estado->value,
            'tipo_tramite' => 'Depósito', 'provincia_origen' => 'Sucumbíos', 'grupo_animal' => 'Macroinvertebrados acuáticos']);
        $fila->created_at = '2026-12-11';

        return $fila->setRelation('recepcionLote', $recepcion);
    };
    $firmada = new Recepcion(['acta_firmada_ruta' => 'acta.pdf', 'firmada_en' => '2026-12-11', 'estado' => 'Verificado Físicamente']);
    $pendiente = clone $firmada;
    $pendiente->acta_envio_pendiente_en = '2026-12-11';
    $corregir = $solicitud('MEPN-INV-DEP-00011', Estado::RequiereCorreccion);
    $conActa = $solicitud('MEPN-INV-DEP-00010', Estado::AprobadaDocumentalmente, $firmada);
    $sinActa = $solicitud('MEPN-INV-DEP-00009', Estado::AprobadaDocumentalmente, $pendiente);

    view()->share('errors', new ViewErrorBag);
    $html = view('gestionprestamosrecepciones::investigador.mis-depositos', [
        'borrador' => null, 'hayFiltros' => false, 'soloEnProceso' => false,
        'filtroTipo' => '', 'filtroEstado' => '', 'filtroDesde' => '', 'filtroHasta' => '',
        'depositos' => collect([$corregir, $conActa, $sinActa]), 'activas' => collect([$corregir]),
        'historial' => collect([$conActa, $sinActa]), 'recepciones' => collect([$conActa->id => $firmada, $sinActa->id => $pendiente]),
    ])->render();

    $doc = new DOMDocument;
    $doc->loadHTML('<meta charset="utf-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    $xpath = new DOMXPath($doc);
    expect($xpath->query('//*[@data-mis-depositos]//th[1][@data-grid-action]'))->toHaveCount(2);
    foreach ([$corregir, $conActa, $sinActa] as $fila) {
        $seccion = $fila === $corregir ? 'en-curso' : 'historial';
        $tr = $xpath->query("//*[@data-mis-depositos='$seccion']//tr[normalize-space(td[2])='$fila->numero']")->item(0);
        expect($tr)->not->toBeNull();
        $menu = $xpath->query('td[1][@data-grid-action]//*[@role="menu"]', $tr)->item(0);
        $boton = $xpath->query('td[1]//button[@popovertarget]', $tr)->item(0);
        expect($boton->getAttribute('popovertarget'))->toBe($menu->getAttribute('id'))
            ->and($boton->getAttribute('aria-label'))->toContain($fila->numero)
            ->and($xpath->query('td[position()>1]//a', $tr))->toHaveCount(0);
        $acciones = [];
        foreach ($xpath->query('.//a[@role="menuitem"]', $menu) as $enlace) {
            $acciones[trim($enlace->textContent)] = $enlace->getAttribute('href');
        }
        $esperadas = ['Ver detalle' => route('prestamos.investigador.deposito.detalle', $fila->id)];
        if ($fila === $corregir) {
            $esperadas['Corregir'] = route('prestamos.investigador.deposito.corregir', $fila->id);
        }
        if ($fila === $conActa) {
            $esperadas['Descargar acta'] = route('prestamos.deposito.acta-recepcion', $fila->id);
        }
        expect($acciones)->toBe($esperadas)
            ->and(str_contains($tr->textContent, 'Acta disponible'))->toBe($fila === $conActa)
            ->and($tr->textContent)->toContain('Sucumbíos', 'Macroinvertebrados acuáticos', '11/12/2026');
    }
});
