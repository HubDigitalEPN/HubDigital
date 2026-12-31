<?php

declare(strict_types=1);

use App\Enums\RolUsuario;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;
use Livewire\Livewire;
use Modules\GestionPrestamosRecepciones\Application\Ports\EventPublisherPort;
use Modules\GestionPrestamosRecepciones\Application\Ports\ExtraccionDatosDocumentoPort;
use Modules\GestionPrestamosRecepciones\Application\Ports\OriginalActaRecepcionPort;
use Modules\GestionPrestamosRecepciones\Application\Ports\ValidacionFirmaElectronicaPort;
use Modules\GestionPrestamosRecepciones\Application\UseCases\AprobarDocumentalmenteSolicitud\AprobarDocumentalmenteSolicitudHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\AprobarDocumentalmenteSolicitud\AprobarDocumentalmenteSolicitudInput;
use Modules\GestionPrestamosRecepciones\Application\UseCases\AprobarRecepcionLote\AprobarRecepcionLoteHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\AprobarRecepcionLote\AprobarRecepcionLoteInput;
use Modules\GestionPrestamosRecepciones\Application\UseCases\AprobarRecepcionLote\AprobarRecepcionLoteOutput;
use Modules\GestionPrestamosRecepciones\Application\UseCases\CompletarDatosManualmente\CompletarDatosManualesHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\CompletarDatosManualmente\CompletarDatosManualesInput;
use Modules\GestionPrestamosRecepciones\Application\UseCases\EnviarSolicitudDeposito\EnviarSolicitudDepositoHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\EnviarSolicitudDeposito\EnviarSolicitudDepositoInput;
use Modules\GestionPrestamosRecepciones\Application\UseCases\IniciarRecepcionLote\IniciarRecepcionLoteHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\IniciarRecepcionLote\IniciarRecepcionLoteInput;
use Modules\GestionPrestamosRecepciones\Domain\Entities\MatrizEspecies;
use Modules\GestionPrestamosRecepciones\Domain\Entities\SolicitudDeposito;
use Modules\GestionPrestamosRecepciones\Domain\Repositories\MatrizEspeciesRepositoryInterface;
use Modules\GestionPrestamosRecepciones\Domain\Repositories\SolicitudDepositoRepositoryInterface;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\DatosIntegradosDocumento;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\DetalleValidacionFirma;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\EstadoRecepcionLote;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\EstadoSolicitudDeposito;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\ItemChecklistRecepcion;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\NumeroSolicitudDeposito;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\ResultadoValidacionFirma;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\TipoTramite;
use Modules\GestionPrestamosRecepciones\Infrastructure\Notifications\LoteRecibidoParaActaNotification;
use Modules\GestionPrestamosRecepciones\Infrastructure\Notifications\NuevaSolicitudPorRevisarNotification;
use Modules\GestionPrestamosRecepciones\Infrastructure\Adapters\JavaValidacionFirmaElectronicaAdapter;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\RecepcionLoteEloquentModel;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\SolicitudDepositoEloquentModel;
use Modules\GestionPrestamosRecepciones\Infrastructure\Storage\DirectorioTemporalHubDigital;
use Modules\GestionPrestamosRecepciones\Presentation\Http\Controllers\Curador\GestionActaRecepcion;
use Modules\GestionPrestamosRecepciones\Presentation\Http\Controllers\Investigador\RegistroSolicitudDeposito;
use Modules\GestionPrestamosRecepciones\Tests\Infrastructure\Adapters\FakeEventPublisherAdapter;



test('el depósito completo persiste actores, documentos, taxonomía, recepción, alerta y acta firmada', function (): void {
    $this->skipUnlessFortifyFeature(Features::registration());

    Notification::fake();
    configurarR2FalsoParaPruebas();

    app()->instance(EventPublisherPort::class, new FakeEventPublisherAdapter);
    app()->instance(ExtraccionDatosDocumentoPort::class, new class implements ExtraccionDatosDocumentoPort
    {
        public function extraerDatos(array $documentos): DatosIntegradosDocumento
        {
            expect($documentos)->toHaveCount(2);
            foreach ($documentos as $rutaPrivada) {
                expect(app(\Modules\GestionPrestamosRecepciones\Infrastructure\Storage\AlmacenamientoDepositos::class)->existe($rutaPrivada))->toBeTrue();
            }

            return new DatosIntegradosDocumento(
                nroPermisoRecoleccion: 'MAATE-DZ8-2026-1691-OF',
                nroPermisoMovilizacion: 'GUIA-2026-000417',
                grupoAnimal: 'Insecta',
                provinciaOrigen: 'Pichincha',
                localidad: 'Reserva Geobotánica Pululahua',
                origenDonacion: null,
                nombreInvestigador: 'Ana Depositante Prueba',
                nroIndividuos: '12',
                nroMorfoespecies: '1',
                nroLotes: '1',
                metadatosExtraccion: [
                    'requiere_revision_humana' => false,
                    'confianza_global' => 0.99,
                ],
            );
        }
    });
    app()->instance(ValidacionFirmaElectronicaPort::class, new class implements ValidacionFirmaElectronicaPort
    {
        public function verificarFirma(string $rutaAbsoluta): ResultadoValidacionFirma
        {
            return ResultadoValidacionFirma::Firmado;
        }

        public function verificarFirmaDetallada(string $rutaFirmadaAbsoluta, string $rutaOriginalAbsoluta): DetalleValidacionFirma
        {
            expect(is_file($rutaFirmadaAbsoluta))->toBeTrue()
                ->and(is_file($rutaOriginalAbsoluta))->toBeTrue();

            return new DetalleValidacionFirma(
                resultado: ResultadoValidacionFirma::Firmado,
                integridadCriptografica: true,
                documentoCompletoFirmado: true,
                contenidoOficialCoincide: true,
                certificadoVigente: true,
                certificadoConfiable: true,
                aceptadaPorMotor: true,
                formatoFirmaAceptado: true,
                certificado: [
                    'nombre' => 'Firmante de prueba',
                    'tipo_firma' => 'ETSI.CAdES.detached',
                ],
            );
        }
    });

    $this->post(route('register.store'), [
        'first_name' => 'Ana',
        'last_name' => 'Depositante Prueba',
        'email' => 'ana.depositante.e2e@example.test',
        'password' => 'Clave-Segura-2026!',
        'password_confirmation' => 'Clave-Segura-2026!',
        'rol' => RolUsuario::DEPOSITANTE->value,
        'cargo' => 'Consultora ambiental',
        'institucion' => 'Consultoría E2E',
    ])->assertSessionHasNoErrors();

    $depositante = User::query()->where('email', 'ana.depositante.e2e@example.test')->sole();
    $this->get(route('depositos.solicitud.crear'))
        ->assertRedirect(route('verification.notice'));

    $depositante->markEmailAsVerified();
    $this->post(route('logout'));
    $this->post(route('login.store'), [
        'email' => 'ANA.DEPOSITANTE.E2E@EXAMPLE.TEST',
        'password' => 'Clave-Segura-2026!',
    ])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($depositante);
    $this->get(route('depositos.solicitud.crear'))->assertOk();

    $receptor = User::factory()->receptor()->create([
        'email' => 'receptor.e2e@epn.edu.ec',
    ]);
    $curador = User::factory()->curador()->create([
        'email' => 'curador.e2e@epn.edu.ec',
    ]);

    $this->actingAs($depositante)
        ->get(route('prestamos.receptor.depositos'))
        ->assertForbidden();
    $this->actingAs($depositante)
        ->get(route('prestamos.curador.depositos'))
        ->assertForbidden();

    $solicitudes = app(SolicitudDepositoRepositoryInterface::class);
    $solicitud = SolicitudDeposito::crear(
        id: $solicitudes->nextIdentity(),
        numero: NumeroSolicitudDeposito::fromSecuencia(90001),
        investigadorId: (string) $depositante->id,
        tipoTramite: TipoTramite::Deposito->value,
    );
    $solicitud->declararProvincia('Pichincha');
    $solicitudes->guardar($solicitud);
    // El oficio del recorrido integral usa las mismas opciones vigentes que el formulario.
    foreach (['usuarios.cargos_catalogo' => 'Investigador del proyecto', 'usuarios.instituciones_catalogo' => 'Consultoría E2E'] as $tabla => $nombre) {
        DB::table($tabla)->updateOrInsert(['nombre' => $nombre], ['activo' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
    SolicitudDepositoEloquentModel::findOrFail((string) $solicitud->id())->update([
        'documentos_requeridos' => ['Copia de la autorización de recolección (MAE)', 'Copia del permiso de movilización'],
        'solicitud_nombre_permiso' => 'Hernan Augusto Troya Proano',
        'solicitud_cedula' => '1707514251',
        'solicitud_cargo' => 'Investigador del proyecto',
        'solicitud_grupo' => 'Invertebrados terrestres',
        'solicitud_proyecto' => 'Inventario de insectos de prueba',
        'solicitud_institucion' => 'Consultoría E2E',
        'solicitud_correo' => 'ana.depositante.e2e@example.test',
        'solicitud_oficio' => 'E2E-2026-001',
    ]);

    $apiLogin = $this->postJson('/api/login', [
        'email' => $depositante->email,
        'password' => 'Clave-Segura-2026!',
    ])->assertOk();
    $token = (string) $apiLogin->json('token');
    expect($token)->not->toBeEmpty();

    $carga = $this->withToken($token)->post(
        route('api.solicitudes-deposito.documentacion-oficial', (string) $solicitud->id()),
        [
            'documentos' => [
                'Copia de la autorización de recolección (MAE)' => UploadedFile::fake()->createWithContent(
                    'permiso-maate.pdf',
                    pdfValidoParaDepositos('Autorizacion de recoleccion de especimenes. Se otorga la autorizacion a Ana Depositante. Vigencia de la autorizacion de recoleccion: desde 01/01/2026 hasta 31/12/2026. Ministerio del Ambiente, Agua y Transicion Ecologica.'),
                ),
                'Copia del permiso de movilización' => UploadedFile::fake()->createWithContent(
                    'guia-movilizacion.pdf',
                    pdfValidoParaDepositos('Guia de movilizacion de especimenes. Fecha de movilizacion: 28/09/2026. Lugar de origen: Reserva. Lugar de destino: Museo. Medio de transporte: vehiculo. Ministerio del Ambiente, Agua y Transicion Ecologica.'),
                ),
            ],
        ],
        ['Accept' => 'application/json'],
    );
    $carga->assertOk()->assertJsonPath('data.estado', EstadoSolicitudDeposito::EnBorrador->value);

    $expediente = SolicitudDepositoEloquentModel::findOrFail((string) $solicitud->id());
    expect($expediente->nro_permiso_recoleccion)->toBe('MAATE-DZ8-2026-1691-OF')
        ->and($expediente->nro_permiso_movilizacion)->toBe('GUIA-2026-000417')
        ->and($expediente->documentos_adjuntos)->toHaveCount(2)
        ->and($expediente->estado)->toBe(EstadoSolicitudDeposito::EnBorrador->value);
    foreach ($expediente->documentos_adjuntos as $documento) {
        expect(app(\Modules\GestionPrestamosRecepciones\Infrastructure\Storage\AlmacenamientoDepositos::class)->existe($documento['ruta']))->toBeTrue();
    }

    // Las cantidades del permiso son sugerencias; el depositante declara su entrega.
    expect($expediente->nro_individuos)->toBeNull()
        ->and($expediente->datos_faltantes)->toContain('N.º Individuos', 'N.º Morfoespecies', 'N.º Lotes');
    foreach (['N.º Individuos' => '12', 'N.º Morfoespecies' => '1', 'N.º Lotes' => '1'] as $campo => $valor) {
        app(CompletarDatosManualesHandler::class)(new CompletarDatosManualesInput(
            solicitudId: (string) $solicitud->id(), campo: $campo, valor: $valor,
        ));
    }
    expect($expediente->fresh()->datos_ingresados_manualmente)
        ->toContain('N.º Individuos', 'N.º Morfoespecies', 'N.º Lotes');

    $matrices = app(MatrizEspeciesRepositoryInterface::class);
    $matriz = MatrizEspecies::crear(
        id: $matrices->nextIdentity(),
        solicitudId: (string) $solicitud->id(),
        camposDwCPresentes: ['scientificName' => true, 'basisOfRecord' => true],
        tipoTramite: TipoTramite::Deposito->value,
    );
    $registro = $matriz->agregarRegistroEspecimen(
        'Danaus plexippus',
        datosDwC: [
            'scientificName' => 'Danaus plexippus',
            'basisOfRecord' => 'PreservedSpecimen',
        ],
    );
    $matriz->validarRegistroCatalogado($registro);
    $matrices->guardar($matriz);

    // El caso sin firma necesita el motor real: el doble de negocio usado
    // para la documentación adjunta declara aceptable cualquier archivo.
    $validadorNegocio = app(ValidacionFirmaElectronicaPort::class);
    app()->instance(ValidacionFirmaElectronicaPort::class, app(JavaValidacionFirmaElectronicaAdapter::class));
    $this->actingAs($depositante)->post(
        route('depositos.solicitud.firmar', (string) $solicitud->id()),
        [
            'pdf_firmado' => UploadedFile::fake()->createWithContent(
                'solicitud-firmada.pdf',
                pdfValidoParaDepositos('Solicitud de prueba para E2E'),
            ),
            'documento_version' => 1,
        ],
        ['Accept' => 'application/json'],
    )->assertUnprocessable();
    app()->instance(ValidacionFirmaElectronicaPort::class, $validadorNegocio);

    $credencial = certificadoRealDepositoParaPruebas();
    $this->actingAs($depositante)->post(
        route('depositos.solicitud.firmar', (string) $solicitud->id()),
        ['certificado' => $credencial['archivo'], 'clave_certificado' => $credencial['clave'], 'documento_version' => 1],
        ['Accept' => 'application/json'],
    )->assertOk();
    unset($credencial);

    $expediente = $expediente->fresh();
    expect($expediente->solicitud_firmada_ruta)->not->toBeNull()
        ->and($expediente->solicitud_firmada_sha256)->not->toBeNull()
        ->and($expediente->solicitud_firma_metadata['firmante_usuario_id'])->toBe((string) $depositante->id);

    $rutaFirmada = $expediente->solicitud_firmada_ruta;
    $almacenamiento = app(\Modules\GestionPrestamosRecepciones\Infrastructure\Storage\AlmacenamientoDepositos::class);
    $contenidoFirmado = $almacenamiento->obtener($rutaFirmada);
    $this->actingAs($depositante)
        ->get(route('depositos.solicitud.documento', (string) $solicitud->id()))
        ->assertOk()
        ->assertContent($contenidoFirmado);

    $respuestaOriginal = $this->actingAs($depositante)
        ->get(route('depositos.solicitud.documento', [
            'id' => (string) $solicitud->id(),
            'original' => 1,
        ]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    expect($respuestaOriginal->getContent())->not->toBe($contenidoFirmado);

    $directorioVerificacion = DirectorioTemporalHubDigital::crear('verificacion-solicitud-real', 24 * 1024 * 1024);
    try {
        $originalLocal = $directorioVerificacion.DIRECTORY_SEPARATOR.'original.pdf';
        $firmadoLocal = $directorioVerificacion.DIRECTORY_SEPARATOR.'firmado.pdf';
        expect(file_put_contents($originalLocal, $respuestaOriginal->getContent()))->toBeGreaterThan(0)
            ->and(file_put_contents($firmadoLocal, $contenidoFirmado))->toBeGreaterThan(0);
        $verificacionReal = app(JavaValidacionFirmaElectronicaAdapter::class)
            ->verificarFirmaDetallada($firmadoLocal, $originalLocal);
        expect($verificacionReal->integridadCriptografica)->toBeTrue()
            ->and($verificacionReal->contenidoOficialCoincide)->toBeTrue();
    } finally {
        DirectorioTemporalHubDigital::eliminar($directorioVerificacion);
    }

    $almacenamiento->guardarContenido($rutaFirmada, $contenidoFirmado."\ncontenido alterado", 'application/pdf');
    $this->actingAs($depositante)
        ->get(route('depositos.solicitud.documento', (string) $solicitud->id()))
        ->assertConflict();
    expect(fn () => app(EnviarSolicitudDepositoHandler::class)(new EnviarSolicitudDepositoInput(
        solicitudId: (string) $solicitud->id(),
    )))->toThrow(DomainException::class, 'Debes generar y firmar electrónicamente');
    $almacenamiento->guardarContenido($rutaFirmada, $contenidoFirmado, 'application/pdf');

    $almacenamiento->eliminar($rutaFirmada);
    $this->actingAs($depositante)
        ->get(route('depositos.solicitud.documento', (string) $solicitud->id()))
        ->assertConflict();
    expect(fn () => app(EnviarSolicitudDepositoHandler::class)(new EnviarSolicitudDepositoInput(
        solicitudId: (string) $solicitud->id(),
    )))->toThrow(DomainException::class, 'Debes generar y firmar electrónicamente');
    $almacenamiento->guardarContenido($rutaFirmada, $contenidoFirmado, 'application/pdf');

    app(EnviarSolicitudDepositoHandler::class)(new EnviarSolicitudDepositoInput(
        solicitudId: (string) $solicitud->id(),
    ));
    expect($expediente->fresh()->estado)->toBe(EstadoSolicitudDeposito::PendienteDeRevisionPorCuraduria->value);
    Notification::assertSentTo($curador, NuevaSolicitudPorRevisarNotification::class);

    $this->actingAs($curador)
        ->get(route('prestamos.curador.deposito.revisar', (string) $solicitud->id()))
        ->assertOk()
        ->assertSee('Aprobar solicitud');

    app(AprobarDocumentalmenteSolicitudHandler::class)(new AprobarDocumentalmenteSolicitudInput(
        solicitudId: (string) $solicitud->id(),
        curadorId: (string) $curador->id,
    ));
    $expediente = $expediente->fresh();
    expect($expediente->estado)->toBe(EstadoSolicitudDeposito::AprobadaDocumentalmente->value)
        ->and($expediente->codigo_qr)->toMatch('/^LOTE-[A-Z0-9]{6}$/');

    $urlIngreso = url(app(\Modules\GestionPrestamosRecepciones\Infrastructure\Services\DocumentoIngresoDeposito::class)->urlQr($expediente));
    $this->actingAs($receptor)
        ->get(route('prestamos.lote.resolver', $expediente->codigo_qr))
        ->assertRedirect($urlIngreso);
    $this->actingAs($curador)
        ->get(route('prestamos.lote.resolver', $expediente->codigo_qr))
        ->assertRedirect($urlIngreso);
    $this->actingAs($depositante)
        ->get(route('prestamos.lote.resolver', $expediente->codigo_qr))
        ->assertRedirect(route('prestamos.investigador.deposito.detalle', (string) $solicitud->id()));

    $this->actingAs($receptor)
        ->get($urlIngreso)
        ->assertOk();
    expect(RecepcionLoteEloquentModel::where('solicitud_deposito_id', (string) $solicitud->id())->exists())->toBeFalse();
    $this->actingAs($depositante)
        ->get(route('prestamos.receptor.deposito.recepcion', (string) $solicitud->id()))
        ->assertForbidden();

    // La recepción histórica ya iniciada conserva su checklist y acta final.
    app(IniciarRecepcionLoteHandler::class)(new IniciarRecepcionLoteInput(
        solicitudId: (string) $solicitud->id(),
        receptorId: (string) $receptor->id,
    ));

    $recepcion = RecepcionLoteEloquentModel::query()
        ->where('solicitud_deposito_id', (string) $solicitud->id())
        ->sole();
    expect($recepcion->estado)->toBe(EstadoRecepcionLote::EnVerificacion->value);
    $this->actingAs($receptor)
        ->get(route('prestamos.receptor.deposito.recepcion', (string) $solicitud->id()))->assertOk();
    $this->actingAs($curador)
        ->get(route('prestamos.receptor.deposito.recepcion', (string) $solicitud->id()))->assertOk();

    $resultadoRecepcion = app(AprobarRecepcionLoteHandler::class)(new AprobarRecepcionLoteInput(
        solicitudId: (string) $solicitud->id(),
        receptorId: (string) $receptor->id,
        itemsVerificacion: array_map(
            static fn (ItemChecklistRecepcion $item): array => [
                'item' => $item->value,
                'resultado' => $item->resultadoConforme(),
            ],
            ItemChecklistRecepcion::cases(),
        ),
    ));
    expect($resultadoRecepcion)->toBeInstanceOf(AprobarRecepcionLoteOutput::class)
        ->and($recepcion->fresh()->estado)->toBe(EstadoRecepcionLote::VerificadoFisicamente->value);
    Notification::assertSentTo($curador, LoteRecibidoParaActaNotification::class);

    $this->actingAs($curador)
        ->get(route('prestamos.curador.deposito.acta', (string) $solicitud->id()))
        ->assertOk();
    Livewire::actingAs($curador)
        ->test(GestionActaRecepcion::class, ['id' => (string) $solicitud->id()])
        ->call('generar')
        ->assertHasNoErrors();
    $original = app(OriginalActaRecepcionPort::class)->obtenerVerificado((string) $solicitud->id());

    $this->actingAs($curador)->post(
        route('prestamos.curador.deposito.acta.firmar', (string) $solicitud->id()),
        [
            'pdf_firmado' => UploadedFile::fake()->createWithContent(
                'acta-final-firmada.pdf',
                pdfValidoParaDepositos('Acta final de prueba para E2E'),
            ),
            'original_referencia' => $original['referencia'],
            'original_sha256' => $original['sha256'],
        ],
        ['Accept' => 'application/json'],
    )->assertOk();

    $recepcion = $recepcion->fresh();
    expect($recepcion->acta_firmada_ruta)->not->toBeNull()
        ->and($recepcion->firma_metadata['firmante_usuario_id'])->toBe((string) $curador->id)
        ->and($recepcion->firma_metadata['proposito'])->toBe('acta_final_recepcion');
    expect($almacenamiento->existe($recepcion->acta_firmada_ruta))->toBeTrue();

    $this->actingAs($depositante)
        ->get(route('prestamos.deposito.acta-recepcion', (string) $solicitud->id()))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

test('un borrador incompleto requiere preparar el oficio y el servidor rechaza su firma', function (): void {
    configurarR2FalsoParaPruebas();
    $depositante = User::factory()->depositante()->create();
    $borrador = SolicitudDepositoEloquentModel::query()->create([
        'id' => (string) \Illuminate\Support\Str::uuid(),
        'numero' => 'MEPN-INV-DEP-'.random_int(70000, 99999),
        'investigador_id' => (string) $depositante->id,
        'tipo_tramite' => TipoTramite::Deposito->value,
        'estado' => EstadoSolicitudDeposito::EnBorrador->value,
        'paso_actual' => 0,
        'documentos_adjuntos' => [],
        'datos_faltantes' => [],
        'solicitud_documento_version' => 1,
    ]);
    Livewire::actingAs($depositante)->test(RegistroSolicitudDeposito::class)
        ->assertSet('solicitudCambiosPendientes', true)
        ->assertSee('Generar PDF')->assertDontSee('Firmar PDF')
        ->assertSee('generarPdfSolicitud', false)
        ->call('visualizarPdfSolicitud')->assertHasNoErrors()
        ->assertSet('mostrarVistaPdfSolicitud', true)
        ->assertSee('Vista previa completa de la solicitud de depósito');
    $antesDeLaVistaPrevia = $borrador->fresh()->getAttributes();
    $vistaPrevia = $this->actingAs($depositante)->post(route('depositos.solicitud.vista-previa'), [
        'solicitud_nombre_permiso' => 'Titular de vista previa',
    ])->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($vistaPrevia->getContent())->toStartWith('%PDF-');
    expect($borrador->fresh()->getAttributes())->toBe($antesDeLaVistaPrevia);
    $this->postJson(route('depositos.solicitud.vista-previa'), ['solicitud_nombre_permiso' => ['valor no textual']])
        ->assertUnprocessable()->assertJsonValidationErrors('solicitud_nombre_permiso');
    $this->actingAs($depositante)->postJson(route('depositos.solicitud.firmar', (string) $borrador->id), [
        'certificado' => UploadedFile::fake()->create('prueba.p12', 1, 'application/x-pkcs12'),
        'clave_certificado' => 'clave de prueba',
        'documento_version' => 1,
    ])->assertUnprocessable()->assertJsonValidationErrors('solicitud')
        ->assertJsonPath('errors.solicitud.0', 'Completa y guarda los campos obligatorios del oficio antes de firmar.');
    expect($borrador->fresh()->solicitud_firmada_ruta)->toBeNull();
});

test('la fecha del oficio corresponde a Quito al cruzar medianoche UTC y no modifica el modelo', function (): void {
    $solicitud = new SolicitudDepositoEloquentModel([
        'numero' => 'MEPN-INV-DEP-90001',
        'solicitud_nombre_permiso' => 'Titular de prueba', 'solicitud_cedula' => '1707514251',
        'solicitud_cargo' => 'Investigador', 'solicitud_grupo' => 'Macroinvertebrados acuáticos',
        'solicitud_proyecto' => 'Proyecto de prueba', 'solicitud_institucion' => 'Escuela Politécnica Nacional',
        'solicitud_correo' => 'titular@example.test', 'solicitud_oficio' => 'QA-FECHA-001',
    ]);
    $solicitud->created_at = \Carbon\Carbon::parse('2026-10-13 00:30:00', 'UTC');
    $antes = $solicitud->getAttributes();
    $html = view('gestionprestamosrecepciones::pdf.solicitud-deposito', [
        'solicitud' => $solicitud,
        'perfilFirma' => \Modules\GestionPrestamosRecepciones\Presentation\Support\PerfilFirmaPdf::solicitudDepositante(),
    ])->render();
    expect($html)->toContain('Quito, 12 de octubre de 2026', 'Curador<br>')->not->toContain('Jefe<br>')
        ->and($solicitud->getAttributes())->toBe($antes);
});

test('Generar PDF guarda solo catálogos activos y no permite editar la redacción del oficio', function (): void {
    configurarR2FalsoParaPruebas();
    foreach (['usuarios.cargos_catalogo' => 'Investigador del proyecto', 'usuarios.instituciones_catalogo' => 'Laboratorio de prueba'] as $tabla => $nombre) {
        \Illuminate\Support\Facades\DB::table($tabla)->updateOrInsert(['nombre' => $nombre], ['activo' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
    $depositante = User::factory()->depositante()->create();
    $component = Livewire::actingAs($depositante)->test(RegistroSolicitudDeposito::class)
        ->set('solicitudNombrePermiso', 'Titular de prueba')
        ->set('solicitudCedula', '1707514251')
        ->set('solicitudCargo', 'Investigador del proyecto')
        ->set('solicitudInstitucion', 'Laboratorio de prueba')
        ->set('solicitudGrupo', 'Macroinvertebrados acuáticos')
        ->set('solicitudProyecto', 'MONITOREO DE LA LAGUNA LIMPIOPUNGO')
        ->set('solicitudCorreo', $depositante->email)
        ->set('solicitudOficio', 'QA-AUTO-001')
        ->assertHasNoErrors()
        ->assertSet('solicitudCambiosPendientes', true)
        ->assertSet('solicitudId', null)
        ->assertSee('Generar PDF')->assertDontSee('Firmar PDF');
    expect(SolicitudDepositoEloquentModel::where('investigador_id', $depositante->id)->exists())->toBeFalse();
    $component->call('generarPdfSolicitud')->assertHasNoErrors()
        ->assertSet('solicitudCambiosPendientes', false);
    $borrador = SolicitudDepositoEloquentModel::where('investigador_id', $depositante->id)->sole();
    expect($component->get('solicitudId'))->toBe((string) $borrador->id)
        ->and($borrador->solicitud_documento_version)->toBe(1);
    $component->assertSet('mostrarVistaPdfSolicitud', true)
        ->assertSee('Firmar PDF')->assertDontSee('PDF Generado')
        ->assertSee('PDF completo de la solicitud de depósito')
        ->assertDontSee('Texto del oficio · revisar');
    expect($borrador->fresh()->solicitud_documento_version)->toBe(1);
    $component->set('mostrarVistaPdfSolicitud', false);
    $component->set('solicitudCargo', 'Cargo escrito libremente')
        ->set('solicitudNombrePermiso', 'Titular actualizado')
        ->set('solicitudGrupo', 'Grupo libre')
        ->set('solicitudOficio', '')
        ->assertHasNoErrors()->assertSet('solicitudCambiosPendientes', true)
        ->assertDontSee('Firmar PDF')->assertSee('Generar PDF')
        ->call('generarPdfSolicitud')
        ->assertHasErrors(['solicitudCargo', 'solicitudGrupo', 'solicitudOficio']);
    expect($borrador->fresh()->solicitud_cargo)->toBe('Investigador del proyecto')
        ->and($borrador->fresh()->solicitud_nombre_permiso)->toBe('Titular de prueba')
        ->and($borrador->fresh()->solicitud_documento_version)->toBe(1);
    $component->set('solicitudCargo', 'Investigador del proyecto')
        ->set('solicitudGrupo', 'Macroinvertebrados acuáticos')
        ->set('solicitudOficio', 'QA-AUTO-002')
        ->call('generarPdfSolicitud')->assertHasNoErrors()->assertSee('Firmar PDF');
    expect($borrador->fresh()->solicitud_documento_version)->toBe(2);
    $antes = $borrador->fresh()->getAttributes();
    expect(fn () => $component->set('solicitudTexto', 'Texto enviado fuera del formulario.'))
        ->toThrow(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
    expect($borrador->fresh()->getAttributes())->toBe($antes);
});

test('editar no valida ningún campo y generar PDF valida la solicitud completa', function (): void {
    configurarR2FalsoParaPruebas();
    $depositante = User::factory()->depositante()->create();
    $component = Livewire::actingAs($depositante)->test(RegistroSolicitudDeposito::class)
        ->set('solicitudCorreo', 'correo incorrecto')->assertHasNoErrors()
        ->set('solicitudNombrePermiso', 'Titular de prueba')->assertHasNoErrors()
        ->assertSet('solicitudId', null)
        ->call('generarPdfSolicitud')->assertHasErrors(['solicitudCorreo', 'solicitudGrupo', 'solicitudProyecto', 'solicitudOficio']);
    expect(SolicitudDepositoEloquentModel::where('investigador_id', (string) $depositante->id)->exists())->toBeFalse();
});

test('el oficio sin firma no avanza y al descartar el borrador se elimina su PDF firmado de R2', function (): void {
    configurarR2FalsoParaPruebas();
    foreach (['usuarios.cargos_catalogo' => 'Investigador del proyecto', 'usuarios.instituciones_catalogo' => 'Laboratorio de prueba'] as $tabla => $nombre) {
        \Illuminate\Support\Facades\DB::table($tabla)->updateOrInsert(['nombre' => $nombre], ['activo' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
    $depositante = User::factory()->depositante()->create();
    $component = Livewire::actingAs($depositante)->test(RegistroSolicitudDeposito::class)
        ->set('solicitudNombrePermiso', 'Hernan Augusto Troya Proano')
        ->set('solicitudCedula', '1707514251')
        ->set('solicitudCargo', 'Investigador del proyecto')
        ->set('solicitudGrupo', 'Macroinvertebrados acuáticos')
        ->set('solicitudProyecto', 'Inventario de prueba')
        ->set('solicitudInstitucion', 'Laboratorio de prueba')
        ->set('solicitudCorreo', $depositante->email)
        ->set('solicitudOficio', 'QA-2026-001')
        ->call('guardarSolicitudInicial')
        ->assertHasNoErrors()
        ->call('continuarDesdeSolicitud')
        ->assertHasErrors('solicitudFirmada')
        ->assertSet('paso', 0);

    $borrador = SolicitudDepositoEloquentModel::query()
        ->where('investigador_id', (string) $depositante->id)->sole();
    expect($borrador->solicitud_firmada_ruta)->toBeNull()
        ->and($borrador->solicitud_documento_version)->toBe(1);
    \Illuminate\Support\Facades\Http::assertNotSent(
        static fn (\Illuminate\Http\Client\Request $request): bool => $request->method() === 'PUT'
    );

    app()->instance(ValidacionFirmaElectronicaPort::class, new class implements ValidacionFirmaElectronicaPort
    {
        public function verificarFirma(string $rutaAbsoluta): ResultadoValidacionFirma
        {
            return ResultadoValidacionFirma::Firmado;
        }

        public function verificarFirmaDetallada(string $rutaFirmadaAbsoluta, string $rutaOriginalAbsoluta): DetalleValidacionFirma
        {
            return new DetalleValidacionFirma(
                resultado: ResultadoValidacionFirma::Firmado,
                integridadCriptografica: true,
                documentoCompletoFirmado: true,
                contenidoOficialCoincide: true,
                certificadoVigente: true,
                certificadoConfiable: true,
                aceptadaPorMotor: true,
                formatoFirmaAceptado: true,
            );
        }
    });

    $credencial = certificadoRealDepositoParaPruebas();
    $this->actingAs($depositante)->post(
        route('depositos.solicitud.firmar', (string) $borrador->id),
        ['certificado' => $credencial['archivo'], 'clave_certificado' => $credencial['clave'], 'documento_version' => 1],
        ['Accept' => 'application/json'],
    )->assertOk();
    unset($credencial);

    $ruta = $borrador->fresh()->solicitud_firmada_ruta;
    expect($ruta)->not->toBeNull();
    $almacenamiento = app(\Modules\GestionPrestamosRecepciones\Infrastructure\Storage\AlmacenamientoDepositos::class);
    expect($almacenamiento->existe($ruta))->toBeTrue();

    Livewire::actingAs($depositante)->test(RegistroSolicitudDeposito::class)
        ->assertSee('Ir al paso 2 Trámite')->assertDontSee('Visualizar PDF')
        ->assertDontSee('data-pdf-generated-check', false)
        ->assertDontSee('wire:click.prevent="visualizarPdfSolicitud"', false)
        ->call('continuarDesdeSolicitud')
        ->assertHasNoErrors()
        ->assertSet('paso', 1)
        ->call('descartarBorrador')
        ->assertHasNoErrors();

    expect(SolicitudDepositoEloquentModel::query()->whereKey($borrador->id)->exists())->toBeFalse()
        ->and($almacenamiento->existe($ruta))->toBeFalse();
});
