<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Modules\GestionPrestamosRecepciones\Presentation\Http\Controllers\Investigador\RegistroSolicitudDeposito;

uses(Tests\InfrastructureTestCase::class);

it('valida la edición de un campo sin consultar los otros catálogos ni arrastrar avisos anteriores', function (): void {
    $oficio = new RegistroSolicitudDeposito;
    $oficio->solicitudCargo = 'Cargo aún sin confirmar';
    $oficio->solicitudInstitucion = 'Institución aún sin confirmar';
    $oficio->addError('solicitudProyecto', 'Error anterior');
    $oficio->updating('solicitudCorreo');
    $oficio->solicitudCorreo = 'sin-arroba';
    $oficio->updated('solicitudCorreo');
    expect($oficio->getErrorBag()->keys())->toBe(['solicitudCorreo']);
    $oficio->updating('solicitudNombrePermiso');
    $oficio->solicitudNombrePermiso = 'Nombre del titular';
    $oficio->updated('solicitudNombrePermiso');
    expect($oficio->getErrorBag()->isEmpty())->toBeTrue()
        ->and($oficio->solicitudCamposPendientes)->toBe(['solicitudCorreo' => true])
        ->and($oficio->solicitudId)->toBeNull();
});

it('reserva la validación general para Generar PDF incluso si el último campo es inválido', function (): void {
    $oficio = new RegistroSolicitudDeposito;
    $oficio->updating('solicitudTipoIdentificacion');
    $oficio->solicitudTipoIdentificacion = 'pasaporte';
    $oficio->updated('solicitudTipoIdentificacion');
    expect($oficio->getErrorBag()->isEmpty())->toBeTrue()
        ->and($oficio->solicitudCamposPendientes)->toBe(['solicitudCedula' => true]);

    $oficio->updating('solicitudCorreo');
    $oficio->solicitudCorreo = 'incompleto';
    $oficio->updated('solicitudCorreo');
    expect($oficio->getErrorBag()->keys())->toBe(['solicitudCorreo']);
    try {
        app()->call([$oficio, 'generarPdfSolicitud']);
        $this->fail('Se permitió generar el PDF incompleto.');
    } catch (ValidationException $fallo) {
        expect(array_keys($fallo->errors()))->toEqualCanonicalizing([
            'solicitudNombrePermiso', 'solicitudCedula', 'solicitudCargo', 'solicitudGrupo',
            'solicitudProyecto', 'solicitudInstitucion', 'solicitudCorreo', 'solicitudOficio',
        ]);
    }
    $oficio->updating('solicitudCorreo');
    $oficio->solicitudCorreo = 'correo@example.test';
    $oficio->updated('solicitudCorreo');
    expect($oficio->getErrorBag()->isEmpty())->toBeTrue()
        ->and($oficio->solicitudCamposPendientes)->not->toHaveKey('solicitudCorreo')
        ->and($oficio->solicitudCamposPendientes)->toHaveKey('solicitudOficio')
        ->and($oficio->solicitudId)->toBeNull();
});
