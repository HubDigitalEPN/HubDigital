<?php

declare(strict_types=1);

use App\Enums\RolUsuario;
use App\Livewire\Administracion\GestionAccesos;
use App\Models\User;
use App\Support\PermisosPantalla;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\GestionPrestamosRecepciones\Infrastructure\Notifications\ActaRecepcionFirmadaNotification;
use Modules\GestionPrestamosRecepciones\Infrastructure\Notifications\EntregaFisicaAnunciadaNotification;
use Modules\GestionPrestamosRecepciones\Infrastructure\Notifications\EstadoEntregaNotification;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\RecepcionLoteEloquentModel;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\SolicitudDepositoEloquentModel as Solicitud;
use Modules\GestionPrestamosRecepciones\Infrastructure\Services\DocumentoIngresoDeposito;
use Modules\GestionPrestamosRecepciones\Infrastructure\Services\EnvioActaRecepcion;
use Modules\GestionPrestamosRecepciones\Infrastructure\Services\ProgramacionEntregaDeposito;
use Modules\GestionPrestamosRecepciones\Infrastructure\Services\RecepcionQrDeposito;
use Modules\GestionPrestamosRecepciones\Presentation\Http\Controllers\Curador\ContenidoRecepcion;
use Modules\GestionPrestamosRecepciones\Presentation\Http\Controllers\Curador\GestionActaRecepcion;
use Modules\GestionPrestamosRecepciones\Presentation\Http\Controllers\Receptor\BandejaRecepciones;
use Modules\GestionPrestamosRecepciones\Presentation\Support\FechaEcuador;
use Smalot\PdfParser\Parser;
use Tests\DatabaseFeatureTestCase;

uses(DatabaseFeatureTestCase::class);

function cuentasEntregaActa(): array
{
    $dueno = User::query()->where('email_normalizado', 'hernan.troya@yahoo.com')->first()
        ?? User::factory()->depositante()->create(['email' => 'hernan.troya@yahoo.com']);
    $curador = User::query()->where('email_normalizado', 'adrian.troya@epn.edu.ec')->first()
        ?? User::factory()->curador()->create(['email' => 'adrian.troya@epn.edu.ec']);
    $dueno->sincronizarRoles([RolUsuario::DEPOSITANTE, RolUsuario::RECEPTOR], RolUsuario::DEPOSITANTE);

    return [$dueno, $curador];
}

function solicitudEntregaActa(User $dueno): Solicitud
{
    return Solicitud::create([
        'id' => (string) Str::uuid(),
        'numero' => 'MEPN-INV-DEP-'.random_int(60000, 99999),
        'investigador_id' => $dueno->id, 'tipo_tramite' => 'Depósito', 'estado' => 'Aprobada Documentalmente',
        'codigo_qr' => 'LOTE-'.strtoupper(Str::random(6)), 'aprobada_en' => now(),
        'grupo_animal' => 'Macroinvertebrados acuáticos', 'nro_lotes' => 1, 'nro_individuos' => 25, 'nro_morfoespecies' => 8,
        'solicitud_proyecto' => 'Monitoreo de agua', 'provincia_origen' => 'El Oro', 'localidad' => 'Santa Rosa',
        'documentos_adjuntos' => [], 'datos_faltantes' => [],
    ]);
}

test('recepción abre el QR de la pantalla, el QR del PDF y el código manual del lote', function (): void {
    [$dueno] = cuentasEntregaActa();
    $solicitud = solicitudEntregaActa($dueno);
    $urlLote = route('prestamos.lote.resolver', $solicitud->codigo_qr);
    $urlIngreso = url(app(DocumentoIngresoDeposito::class)->urlQr($solicitud));

    $this->actingAs($dueno)->withSession(['rol_activo' => RolUsuario::RECEPTOR->value]);

    foreach ([$urlLote, $urlIngreso, strtolower($solicitud->codigo_qr)] as $lectura) {
        Livewire::test(BandejaRecepciones::class)
            ->set('codigoQr', $lectura)
            ->call('abrirPorCodigo')
            ->assertHasNoErrors()
            ->assertRedirect($urlLote);
    }

    $this->get($urlLote)->assertRedirect($urlIngreso);
    $this->get($urlIngreso)->assertOk()->assertSee($solicitud->codigo_qr)
        ->assertSee('QR verificado')->assertSee('Monitoreo de agua')->assertSee('Macroinvertebrados acuáticos')
        ->assertSee('Morfoespecies')->assertSee('Datos del expediente')->assertSee('Finalizar')
        ->assertDontSee('hub-pasos-recepcion')->assertDontSee('Recibir lote');
    expect($solicitud->fresh()->recepcion_qr_en)->toBeNull();
});

test('recepción rechaza códigos ajenos y discrepancias de lote sin registrar entregas', function (): void {
    [$dueno] = cuentasEntregaActa();
    $solicitud = solicitudEntregaActa($dueno);
    $this->actingAs($dueno)->withSession(['rol_activo' => RolUsuario::RECEPTOR->value]);
    $externo = 'https://otro.example/prestamos/lote/'.$solicitud->codigo_qr;
    $cruzado = url('/depositos/ingreso/'.Str::uuid().'/validar/'.$solicitud->codigo_qr);
    $alterado = url(app(DocumentoIngresoDeposito::class)->urlQr($solicitud)).'0';
    foreach ([$externo, '//otro.example/prestamos/lote/'.$solicitud->codigo_qr, $cruzado, $alterado, 'QR de otro sistema'] as $codigo) {
        Livewire::test(BandejaRecepciones::class)
            ->set('codigoQr', $codigo)
            ->call('abrirPorCodigo')
            ->assertHasErrors('codigoQr')
            ->assertNoRedirect();
    }
    expect($solicitud->fresh()->recepcion_qr_en)->toBeNull();
});

test('la fecha alternativa, recepción parcial y reentrega conservan los eventos de un solo lote', function (): void {
    Notification::fake();
    [$dueno, $curador] = cuentasEntregaActa();
    $solicitud = solicitudEntregaActa($dueno);
    $programacion = app(ProgramacionEntregaDeposito::class);
    $recepcion = app(RecepcionQrDeposito::class);
    $fecha = now(FechaEcuador::ZONA)->addDays(2)->setTime(8, 30);
    $programacion->anunciar($solicitud->id, $dueno, $fecha->format('Y-m-d\TH:i'), 3, 'Material delicado');
    Notification::assertSentTo($curador, EntregaFisicaAnunciadaNotification::class);
    $aviso = Notification::sent($curador, EntregaFisicaAnunciadaNotification::class)->first();
    expect($aviso->toArray($curador)['mensaje'])->toContain($fecha->format('d/m/Y H:i'), 'Material delicado');

    $this->actingAs($dueno)->withSession(['rol_activo' => RolUsuario::RECEPTOR->value]);
    $programacion->responder($solicitud->id, $dueno, $fecha->addDay()->format('Y-m-d\TH:i'));
    expect($solicitud->fresh()->entrega_estado)->toBe('alternativa');
    $programacion->confirmarAlternativa($solicitud->id, $dueno);
    expect($solicitud->fresh()->entrega_estado)->toBe('confirmada')
        ->and($solicitud->fresh()->recepcion_qr_en)->toBeNull();

    expect(fn () => $recepcion->decidir($solicitud->id, $solicitud->codigo_qr, $dueno, true, frascos: 2))
        ->toThrow(ValidationException::class);
    $recepcion->decidir($solicitud->id, $solicitud->codigo_qr, $dueno, true, 'Falta un frasco', 2);
    expect($solicitud->fresh()->entrega_frascos_recibidos)->toBe(2);
    Notification::assertSentTo($curador, EstadoEntregaNotification::class,
        fn ($aviso) => str_contains($aviso->motivo, 'Falta un frasco'));

    Livewire::actingAs($dueno)->test(ContenidoRecepcion::class, ['id' => $solicitud->id])
        ->set('conformidad', 'no')->set('observacion', 'Material distinto al declarado')
        ->call('finalizar')->assertHasNoErrors();
    expect($solicitud->fresh()->flujoIngreso()->discrepaContenido())->toBeTrue();
    $programacion->anunciar($solicitud->id, $dueno, $fecha->addDays(2)->format('Y-m-d\TH:i'), 3, null);
    $recepcion->decidir($solicitud->id, $solicitud->codigo_qr, $dueno, true, frascos: 3);
    expect($solicitud->fresh()->flujoIngreso()->discrepaContenido())->toBeFalse()
        ->and(RecepcionLoteEloquentModel::query()->where('solicitud_deposito_id', $solicitud->id)->count())->toBe(1);
});

test('editar el acta cambia el PDF oficial y el envío separado se registra una vez', function (): void {
    Notification::fake();
    Storage::fake('local');
    config(['deposit-storage.driver' => 'local', 'deposit-storage.require_remote' => false]);
    [$dueno, $curador] = cuentasEntregaActa();
    $solicitud = solicitudEntregaActa($dueno);
    $lote = RecepcionLoteEloquentModel::create([
        'id' => (string) Str::uuid(), 'solicitud_deposito_id' => $solicitud->id, 'codigo_qr' => $solicitud->codigo_qr,
        'tipo_tramite' => 'Depósito', 'estado' => 'Verificado Físicamente', 'estado_coleccion' => 'Temporal',
        'items_verificacion' => [], 'observaciones' => [], 'recibido_por' => $dueno->id,
        'verificado_en' => now(),
    ]);
    $this->actingAs($curador)->withSession(['rol_activo' => RolUsuario::CURADOR->value]);
    $edicion = Livewire::actingAs($curador)->test(GestionActaRecepcion::class, ['id' => $solicitud->id])
        ->set('borrador.proyecto', 'Monitoreo del río')
        ->call('generar')->assertHasNoErrors();
    $original = $lote->fresh();
    expect($original->acta_original_version)->toBe(1)
        ->and($original->acta_borrador['proyecto'])->toBe('Monitoreo del río');
    $edicion->set('borrador.proyecto', 'Proyecto actualizado')
        ->call('generar')->assertHasNoErrors();
    $nueva = $lote->fresh();
    $texto = (new Parser())->parseContent(Storage::disk('local')->get($nueva->acta_original_ruta))->getText();
    expect($nueva->acta_original_version)->toBe(2)
        ->and($nueva->acta_original_sha256)->not->toBe($original->acta_original_sha256)
        ->and($texto)->toContain('Proyecto actualizado')
        ->and($texto)->not->toContain('Responsable institucional de recepción', 'Recepción registrada por');

    $nueva->forceFill([
        'acta_firmada_ruta' => $nueva->acta_original_ruta, 'firmada_en' => now(), 'acta_envio_pendiente_en' => now(),
    ])->save();
    expect($nueva->actaDisponibleParaDepositante())->toBeFalse();
    $envio = app(EnvioActaRecepcion::class);
    $envio->enviar($solicitud->id, $curador);
    $envio->enviar($solicitud->id, $curador);
    expect($nueva->fresh()->actaDisponibleParaDepositante())->toBeTrue();
    Notification::assertSentToTimes($dueno, ActaRecepcionFirmadaNotification::class, 1);
    Notification::assertSentToTimes($curador, EstadoEntregaNotification::class, 1);
});

test('la administración única permite revocar una pantalla y protege el acceso administrativo', function (): void {
    [$dueno, $curador] = cuentasEntregaActa();
    $this->actingAs($curador)->withSession(['rol_activo' => RolUsuario::CURADOR->value]);
    $this->get(route('admin.accesos'))->assertOk()->assertSeeText('Usuarios, roles y accesos')
        ->assertSeeText('Entradas de menú')->assertSeeText('Roles y pantallas');
    $control = 'ui:'.str_repeat('a', 32);
    Livewire::actingAs($curador)->test(GestionAccesos::class)
        ->call('registrarElementos', [$control => ['etiqueta' => 'Abrir lote', 'metodo' => 'abrirPorCodigo']])
        ->set('modos.'.sha1($control), 'consulta')
        ->set('modos.'.sha1('pantalla'), 'oculto')
        ->call('guardar')->assertHasNoErrors();
    app()->forgetInstance(PermisosPantalla::class);
    expect(app(PermisosPantalla::class)->modo('prestamos.receptor.depositos', RolUsuario::RECEPTOR->value))->toBe('oculto');
    $this->actingAs($dueno)->withSession(['rol_activo' => RolUsuario::RECEPTOR->value]);
    $this->get(route('prestamos.receptor.depositos'))->assertForbidden();
    $this->get(route('admin.accesos'))->assertForbidden();
});
