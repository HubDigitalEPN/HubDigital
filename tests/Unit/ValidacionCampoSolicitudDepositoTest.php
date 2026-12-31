<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Modules\GestionPrestamosRecepciones\Presentation\Http\Controllers\Investigador\RegistroSolicitudDeposito;

uses(Tests\InfrastructureTestCase::class);

it('editar los campos del oficio no valida, consulta los catálogos ni crea un borrador', function (): void {
    $oficio = new RegistroSolicitudDeposito;
    $datos = [
        'solicitudTipoIdentificacion' => 'pasaporte',
        'solicitudNombrePermiso' => 'Nombre del titular',
        'solicitudCedula' => 'X',
        'solicitudCargo' => 'Cargo sin confirmar',
        'solicitudInstitucion' => 'Institución sin confirmar',
        'solicitudGrupo' => 'Grupo sin confirmar',
        'solicitudProyecto' => 'Proyecto',
        'solicitudCorreo' => 'sin-arroba',
        'solicitudOficio' => 'Oficio',
    ];
    foreach ($datos as $campo => $valor) {
        $oficio->{$campo} = $valor;
        $oficio->updated($campo);
        expect($oficio->getErrorBag()->isEmpty())->toBeTrue()
            ->and($oficio->solicitudId)->toBeNull();
    }
    expect($oficio->solicitudCambiosPendientes)->toBeTrue()
        ->and($oficio->solicitudIdentificacionConsultada)->toBe('')
        ->and($oficio->pdfSolicitudGenerado())->toBeFalse();
});

it('Generar PDF valida el conjunto y solo otro intento reevalúa las correcciones', function (): void {
    $oficio = new RegistroSolicitudDeposito;
    $oficio->solicitudCorreo = 'incompleto';
    $oficio->updated('solicitudCorreo');
    $errores = function () use ($oficio): array {
        try {
            app()->call([$oficio, 'generarPdfSolicitud']);
            $this->fail('Se permitió generar el PDF incompleto.');
        } catch (ValidationException $fallo) {
            return array_keys($fallo->errors());
        }
    };

    $obligatorios = [
        'solicitudNombrePermiso', 'solicitudCedula', 'solicitudCargo', 'solicitudGrupo',
        'solicitudProyecto', 'solicitudInstitucion', 'solicitudOficio',
    ];
    expect($errores())->toEqualCanonicalizing([...$obligatorios, 'solicitudCorreo']);
    $oficio->solicitudCorreo = 'correo@example.test';
    $oficio->updated('solicitudCorreo');
    expect($errores())->toEqualCanonicalizing($obligatorios)
        ->and($oficio->mostrarVistaPdfSolicitud)->toBeFalse()
        ->and($oficio->solicitudId)->toBeNull();
});

it('la vista alterna las acciones del PDF según los nueve campos y conserva el bloqueo al firmar', function (): void {
    // Renderizar el paso aislado sin crear un depósito ni un archivo firmado.
    \Illuminate\Support\Facades\Cache::put('wizard-copy-overrides', []);
    $vista = \Livewire\Livewire::test(new class extends \Livewire\Component
    {
        public const CAMPOS_OFICIO = RegistroSolicitudDeposito::CAMPOS_OFICIO;

        public bool $solicitudFirmada = false;

        public function camposSolicitudBloqueados(): bool { return $this->solicitudFirmada; }

        public function solicitudR2Confirmada(): bool { return $this->solicitudFirmada; }

        public function pdfSolicitudGenerado(): bool { return true; }

        public function render(): \Illuminate\View\View
        {
            return view('gestionprestamosrecepciones::investigador.registro-solicitud-deposito.paso-solicitud', [
                'solicitudId' => 'solo-vista', 'solicitudFirmada' => $this->solicitudFirmada,
                'solicitudCambiosPendientes' => false, 'solicitudDocumentoVersion' => 1,
                'mostrarVistaPdfSolicitud' => false, 'solicitudOficioAnteriorFirmado' => false,
                'cargosCatalogo' => [], 'institucionesCatalogo' => [],
            ] + array_fill_keys(self::CAMPOS_OFICIO, ''));
        }
    });

    $destino = 'wire:target="'.implode(',', RegistroSolicitudDeposito::CAMPOS_OFICIO).'"';
    $vista->assertSee('Visualizar PDF')->assertSee('Firmar PDF')
        ->assertSee('wire:dirty.remove.flex '.$destino, false)
        ->assertSee('wire:dirty '.$destino.' style="display: none"', false)
        ->assertSee('wire:click="generarPdfSolicitud"', false)
        ->set('solicitudFirmada', true)
        ->assertSee('Ver documento firmado')->assertSee('Ir al paso 2 Trámite')
        ->assertDontSee('wire:click="generarPdfSolicitud"', false)
        ->assertDontSee('Firmar PDF')->assertSee('hub-request-fields--locked', false);
});
