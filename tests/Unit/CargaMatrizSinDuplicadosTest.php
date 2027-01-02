<?php

declare(strict_types=1);

use Modules\GestionPrestamosRecepciones\Application\UseCases\CargarMatrizEspecies\CargarMatrizEspeciesHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\CargarMatrizEspecies\CargarMatrizEspeciesInput;
use Modules\GestionPrestamosRecepciones\Domain\Entities\SolicitudDeposito;
use Modules\GestionPrestamosRecepciones\Domain\Services\NormalizadorCamposDwC;
use Modules\GestionPrestamosRecepciones\Tests\Infrastructure\Adapters\FakeEventPublisherAdapter;
use Modules\GestionPrestamosRecepciones\Tests\Infrastructure\Adapters\PassThroughTransactionManagerAdapter;
use Modules\GestionPrestamosRecepciones\Tests\Infrastructure\Persistence\InMemoryMatrizEspeciesRepository;
use Modules\GestionPrestamosRecepciones\Tests\Infrastructure\Persistence\InMemorySolicitudDepositoRepository;

beforeEach(function (): void {
    $solicitudes = new InMemorySolicitudDepositoRepository;
    $this->matrices = new InMemoryMatrizEspeciesRepository;
    $this->eventos = new FakeEventPublisherAdapter;
    $handler = new CargarMatrizEspeciesHandler($solicitudes, $this->matrices,
        new PassThroughTransactionManagerAdapter, $this->eventos, new NormalizadorCamposDwC);
    $this->ids = [];
    foreach (['Depósito', 'Donación'] as $tipo) {
        $solicitud = SolicitudDeposito::crear($solicitudes->nextIdentity(), $solicitudes->nextNumero(), (string) $solicitudes->nextIdentity(), $tipo);
        $solicitudes->guardar($solicitud);
        $this->ids[] = (string) $solicitud->id();
    }
    $this->subir = fn (int $indice, array $registros, array $filas = []) => $handler(new CargarMatrizEspeciesInput(
        $this->ids[$indice], array_fill_keys(array_keys($registros[0]), true), ['scientificName'], [], $registros, $filas
    ));
    $this->fila = ['recordNumber' => 'INV-27', 'scientificName' => 'Atta cephalotes', 'individualCount' => '5', 'sex' => 'hembra'];
});

test('la recarga sin cambios conserva las filas originales y sus revisiones aunque varíe el orden', function (): void {
    $otra = array_replace($this->fila, ['recordNumber' => 'INV-28']);
    $primera = ($this->subir)(0, [$this->fila, $otra], [2, 7]);
    $matriz = $this->matrices->buscarPorSolicitudId($this->ids[0]);
    $ids = array_keys($matriz->registros());
    $matriz->validarRegistroCatalogado($ids[0]);
    $matriz->mantenerNombreOriginal($ids[1], 'Revisión de curaduría');
    $this->matrices->guardar($matriz);
    $eventos = $this->eventos->publishedEvents();

    $segunda = ($this->subir)(0, [$otra, array_reverse($this->fila, true)], [3, 4]);
    expect($primera->sinCambios)->toBeFalse()
        ->and($segunda->sinCambios)->toBeTrue()
        ->and($segunda->filasPorRegistro)->toBe([$ids[1] => 3, $ids[0] => 4])
        ->and($this->matrices->buscarPorSolicitudId($this->ids[0]))->toBe($matriz)
        ->and($this->eventos->publishedEvents())->toBe($eventos);

    $reemplazo = ($this->subir)(0, [array_replace($this->fila, ['individualCount' => '9'])], [2]);
    expect($reemplazo->matrizId)->toBe($primera->matrizId)
        ->and($reemplazo->sinCambios)->toBeFalse()
        ->and($this->matrices->buscarPorSolicitudId($this->ids[0])->registros())->toHaveCount(1);
});

test('el mismo lote admite otros taxones y rechaza el repetido sin sobrescribir la matriz anterior', function (): void {
    $otra = array_replace($this->fila, ['scientificName' => 'Atta colombica']);
    ($this->subir)(0, [$this->fila, $otra], [2, 3]);
    $anterior = $this->matrices->buscarPorSolicitudId($this->ids[0]);
    $repetida = array_replace($this->fila, ['scientificName' => ' ATTA  cephalotes ', 'recordNumber' => 'inv-27', 'individualCount' => '20']);
    expect(fn () => ($this->subir)(0, [$this->fila, $repetida], [4, 18]))->toThrow(DomainException::class, '4 y 18');
    expect($this->matrices->buscarPorSolicitudId($this->ids[0]))->toBe($anterior)
        ->and($anterior->registros())->toHaveCount(2);
});

test('un registro ya importado bloquea todo el segundo lote aunque cambien permisos y representación', function (): void {
    ($this->subir)(0, [$this->fila], [2]);
    $otra = array_replace($this->fila, ['recordNumber' => 'INV-29']);
    $copia = array_replace($this->fila, ['sex' => 'female', 'researchPermit' => 'P-2', 'scientificName' => 'ATTA cephalotes']);
    expect(fn () => ($this->subir)(1, [$otra, $copia], [6, 9]))->toThrow(DomainException::class, 'Fila 9 duplicada');
    expect($this->matrices->buscarPorSolicitudId($this->ids[1]))->toBeNull();
    expect(($this->subir)(1, [array_replace($this->fila, ['eventDate' => '2024-03-20'])], [5])->totalRegistros)->toBe(1);
});

test('sin código se coteja el contenido normalizado y no solamente el nombre', function (): void {
    $fila = $this->fila;
    unset($fila['recordNumber']);
    expect(fn () => ($this->subir)(0, [$fila, array_replace($fila, ['sex' => 'female'])], [2, 8]))
        ->toThrow(DomainException::class, '2 y 8');
    expect(($this->subir)(0, [$fila, array_replace($fila, ['locality' => 'Otra localidad'])], [2, 8])->totalRegistros)->toBe(2);
});

test('corregir una fila conserva las demás y una sugerencia no puede producir dos veces el mismo taxón', function (): void {
    $otra = array_replace($this->fila, ['scientificName' => 'Atta colombica']);
    $primera = ($this->subir)(0, [$this->fila, $otra], [2, 3]);
    $matriz = $this->matrices->buscarPorSolicitudId($this->ids[0]);
    [$estable, $modificado] = array_keys($primera->filasPorRegistro);
    $matriz->validarRegistroCatalogado($estable);
    $this->matrices->guardar($matriz);

    $reemplazo = ($this->subir)(0, [array_replace($otra, ['individualCount' => '7']), $this->fila], [2, 3]);
    $actual = $this->matrices->buscarPorSolicitudId($this->ids[0]);
    $nuevo = array_key_first($reemplazo->filasPorRegistro);
    expect($reemplazo->filasPorRegistro[$estable])->toBe(3)
        ->and($nuevo)->not->toBe($modificado)
        ->and($actual->estadoRegistro($estable)->value)->toBe('Validado Técnicamente');
    expect(fn () => $actual->aceptarSugerencia($nuevo, 'Atta cephalotes'))->toThrow(DomainException::class, 'Registro duplicado');
    expect($actual->estadoRegistro($nuevo)->value)->toBe('Pendiente');
    $actual->aceptarSugerencia($nuevo, 'Atta sexdens');
    expect($actual->estadoRegistro($nuevo)->value)->toBe('Validado Técnicamente');
    $corregida = array_replace($otra, ['individualCount' => '7']);
    expect(fn () => ($this->subir)(0, [$corregida, $corregida], [3, 9]))->toThrow(DomainException::class, '3 y 9');
});
