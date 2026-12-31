<?php

declare(strict_types=1);

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\GestionPrestamosRecepciones\Application\Ports\DatosDepositante;
use Modules\GestionPrestamosRecepciones\Application\Ports\UsuarioNombrePort;
use Modules\GestionPrestamosRecepciones\Application\UseCases\ConsultarDetalleRecepcion\ConsultarDetalleRecepcionOutput;
use Modules\GestionPrestamosRecepciones\Domain\Services\AnalizadorDocumentoAmbiental;
use Modules\GestionPrestamosRecepciones\Infrastructure\Adapters\LocalExtraccionDatosDocumentoAdapter;
use Modules\GestionPrestamosRecepciones\Infrastructure\Documentos\DatosActaRecepcion;
use Modules\GestionPrestamosRecepciones\Infrastructure\Documentos\RepresentanteSolicitud;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\SolicitudDepositoEloquentModel as Solicitud;
use Modules\GestionPrestamosRecepciones\Infrastructure\Services\GeneradorQrSvg;
use Modules\GestionPrestamosRecepciones\Presentation\Support\GeneradorPdfSolicitudDeposito;
use Modules\GestionPrestamosRecepciones\Presentation\Support\PerfilFirmaPdf;
use Smalot\PdfParser\Parser;

uses(Tests\InfrastructureTestCase::class);

it('usa solamente lecturas vigentes sin mezclar los cargos de dos personas', function (): void {
    $s = (new Solicitud)->forceFill([
        'solicitud_nombre_permiso' => 'Pedro Castro', 'solicitud_cargo' => 'Consultor',
        'nombre_investigador_documento' => 'Ana Pérez', 'solicitud_cedula' => '1234567890',
    ]);
    expect(RepresentanteSolicitud::de($s)->nombre)->toBe('Ana Pérez')
        ->and(RepresentanteSolicitud::de($s)->cargo)->toBe('');
    $s->documentos_cargados = ['permiso' => 'actual.pdf', 'guia' => 'guia.pdf'];
    $s->extraccion_metadatos = ['documentos' => [
        'guia' => ['analisis' => ['tipo_detectado' => AnalizadorDocumentoAmbiental::GUIA_MOVILIZACION],
            'contenido_autocompletable' => true, 'representante' => ['nombre' => 'Pedro Silva', 'cargo' => 'Responsable']],
        'permiso' => ['analisis' => ['tipo_detectado' => AnalizadorDocumentoAmbiental::AUTORIZACION_RECOLECCION,
            'evidencias_campos' => ['titular' => ['fragmento' => "Titular: Ana Pérez\nCargo: Directora"]]],
            'contenido_autocompletable' => true],
    ]];
    expect(RepresentanteSolicitud::de($s)->nombre)->toBe('Pedro Castro');
    $s->extraccion_estado = 'completada';
    expect(RepresentanteSolicitud::de($s)->nombre)->toBe('Ana Pérez')
        ->and(RepresentanteSolicitud::de($s)->cargo)->toBe('Directora')
        ->and(RepresentanteSolicitud::paraOficio($s)->solicitud_cedula)->toBeNull()
        ->and($s->solicitud_cedula)->toBe('1234567890');
    $bloqueada = clone $s;
    $bloqueada->extraccion_metadatos = $s->extraccion_metadatos + ['validacion_contenido' => ['autocompletado_habilitado' => false]];
    expect(RepresentanteSolicitud::de($bloqueada)->nombre)->toBe('Pedro Castro');
    $s->solicitud_firmada_en = now();
    expect(RepresentanteSolicitud::paraOficio($s))->toBe($s);
    $s->extraccion_estado = 'procesando';
    expect(RepresentanteSolicitud::de($s)->cargo)->toBe('Consultor');
    $s->extraccion_estado = 'completada';
    $s->extraccion_metadatos = ['documentos' => ['permiso' => ['representante' => null]]];
    expect(RepresentanteSolicitud::de($s)->nombre)->toBe('Pedro Castro');
});

it('lee el PDF adjunto y refleja al representante en oficio, ingreso, recepción y transferencia', function (): void {
    config(['cache.default' => 'array', 'deposit-storage.driver' => 'local',
        'deposit-storage.require_remote' => false, 'deposit-storage.local_disk' => 'prueba-representante']);
    Schema::shouldReceive('hasTable')->andReturnFalse();
    Cache::put('wizard-copy-overrides', []);
    $disco = Storage::fake('prueba-representante');
    $entrada = Pdf::loadHTML('<html><meta charset="utf-8"><body style="font-family: DejaVu Sans">
        <p>Oficio Nro. MAE-DZ8-2026-1691-OF<br>Ministerio del Ambiente<br>
        AUTORIZACIÓN DE RECOLECCIÓN DE VIDA SILVESTRE Nro. 026-2026-OTOR-DZ8-MAE</p>
        <p>Se otorga la autorización a Empresa Ejemplo para el proyecto denominado Estudio de insectos.</p>
        <p>Representante legal: Ana María Pérez<br>Cargo: Directora Ejecutiva</p>
        <p>Grupo biológico a estudiar: Insectos. Responsable de la movilización: José Díaz</p>
        <p>Documento firmado electrónicamente</p></body></html>')->output();
    $disco->put('carta.pdf', $entrada);
    $archivos = ['Copia de la autorización de recolección (MAE)' => 'carta.pdf'];
    $lectura = app(LocalExtraccionDatosDocumentoAdapter::class)->extraerDatos($archivos);
    expect($lectura->metadatosExtraccion['documentos'][array_key_first($archivos)]['contenido_autocompletable'])->toBeTrue();
    $solicitud = (new Solicitud)->forceFill([
        'id' => '00000000-0000-4000-8000-000000000001', 'numero' => 'PRUEBA-001', 'created_at' => now(),
        'tipo_tramite' => 'Depósito', 'solicitud_nombre_permiso' => 'Pedro Castro', 'solicitud_cargo' => 'Consultor',
        'solicitud_institucion' => 'Institución de prueba', 'solicitud_correo' => 'contacto@example.test',
        'solicitud_grupo' => 'Insectos', 'solicitud_proyecto' => 'Estudio de insectos', 'solicitud_oficio' => 'OF-001',
        'solicitud_cedula' => '1790000000001', 'solicitud_tipo_identificacion' => 'ruc', 'solicitud_documento_version' => 1,
        'extraccion_metadatos' => $lectura->metadatosExtraccion, 'extraccion_estado' => 'completada',
        'documentos_cargados' => $archivos, 'aprobada_en' => now(), 'codigo_qr' => 'QR-PRUEBA',
    ]);
    $representante = RepresentanteSolicitud::de($solicitud);
    expect($representante->nombre)->toBe('Ana María Pérez')->and($representante->cargo)->toBe('Directora Ejecutiva');
    $recepcion = new ConsultarDetalleRecepcionOutput(
        $solicitud->id, $solicitud->numero, 'Depósito', 'depositante', null, '1', '8', '1', 'Insectos',
        'Quito', 'PRUEBA-R', 'PRUEBA-M', null, null, true, 'Conforme', null, [], [], null, null,
        false, null, false, null, null, null, null, new DateTimeImmutable, null, null, [],
    );
    $usuarios = Mockery::mock(UsuarioNombrePort::class);
    $usuarios->shouldReceive('obtenerDatosDepositante')->andReturn(new DatosDepositante('Pedro Castro', 'Consultor', null));
    $datos = new DatosActaRecepcion($usuarios);
    $borrador = $datos->paraSolicitud($recepcion, $solicitud);
    $anterior = $datos->paraSolicitud($recepcion, $solicitud, ['destinatario' => 'Pedro Castro', 'cargo' => 'Consultor']);
    $editado = ['destinatario' => 'María Pérez', 'cargo' => 'Directora'];
    expect($anterior['destinatario'])->toBe($representante->nombre)->and($anterior['cargo'])->toBe($representante->cargo)
        ->and($datos->paraSolicitud($recepcion, $solicitud, $editado))->toBe($editado);
    $pdfs = [
        'oficio' => app(GeneradorPdfSolicitudDeposito::class)->generar($solicitud),
        'ingreso' => Pdf::loadView('gestionprestamosrecepciones::pdf.documento-ingreso', [
            'solicitud' => $solicitud, 'representante' => $representante,
            'qr' => base64_encode(GeneradorQrSvg::svg('https://example.test/validar', 220)),
        ])->output(),
        'recepcion' => Pdf::loadView('gestionprestamosrecepciones::pdf.acta-recepcion', [
            'recepcion' => $recepcion, 'borrador' => $borrador, 'fecha' => '1 de enero de 2026', 'versionActa' => 1,
            'perfilFirma' => PerfilFirmaPdf::actaRecepcionCurador(),
        ])->output(),
        'transferencia' => Pdf::loadView('gestionprestamosrecepciones::pdf.acta-transferencia-dominio', [
            'solicitud' => $solicitud, 'representante' => $representante, 'fecha' => now(), 'registros' => collect(), 'curador' => null,
        ])->output(),
    ];
    foreach ($pdfs as $tipo => $pdf) {
        $disco->put($tipo.'.pdf', $pdf);
        $texto = preg_replace('/\s+/u', ' ', (new Parser)->parseFile($disco->path($tipo.'.pdf'))->getText());
        expect($texto)->toContain('Ana María Pérez', 'Directora Ejecutiva')
            ->not->toContain('Pedro Castro', 'Consultor', 'José Díaz');
    }
});
