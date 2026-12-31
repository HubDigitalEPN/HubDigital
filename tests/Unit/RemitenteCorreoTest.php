<?php

declare(strict_types=1);

use App\Mail\SystemMailTest;
use App\Models\SystemMailConfiguration;
use App\Notifications\Auth\QueuedResetPassword;
use App\Services\SystemMailConfigurationService;
use App\Support\TablasCatalogoDatos;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Modules\GestionPrestamosRecepciones\Infrastructure\Notifications\CodigoQrDisponibleNotification;
use Modules\GestionPrestamosRecepciones\Infrastructure\Notifications\Mails\RecordatorioDevolucionMailable;
use Modules\GestionPrestamosRecepciones\Infrastructure\Services\DocumentoIngresoDeposito;
use Tests\InfrastructureTestCase;

uses(InfrastructureTestCase::class);

beforeEach(function () {
    Schema::shouldReceive('hasTable')->andReturnFalse();
    config(['mail.default' => 'array', 'mail.mailers.smtp.transport' => 'array']);
});

test('el correo general usa el nombre institucional y conserva la dirección del entorno', function () {
    $correo = Mail::to('destino@example.invalid')->send(new SystemMailTest);
    $remitente = $correo->getOriginalMessage()->getFrom();

    expect($remitente)->toHaveCount(1)
        ->and($remitente[0]->getName())->toBe('Laboratorio de Invertebrados')
        ->and($remitente[0]->getAddress())->toBe(config('mail.from.address'));
});

test('el SMTP guardado conserva su dirección sin restaurar el alias anterior en acceso, préstamos y depósitos', function () {
    app(SystemMailConfigurationService::class)->apply(new SystemMailConfiguration([
        'from_address' => 'laboratorio@example.invalid',
        'from_name' => 'HubDigital',
    ]));
    $destino = new class extends AnonymousNotifiable {
        public function getEmailForPasswordReset(): string
        {
            return $this->routeNotificationFor('mail');
        }
    };
    $destino->route('mail', 'destino@example.invalid');
    $this->app->instance(DocumentoIngresoDeposito::class, new class {
        public function contenido(string $id): string
        {
            return '%PDF-1.4';
        }
    });

    $canal = app(MailChannel::class);
    $acceso = $canal->send($destino, new QueuedResetPassword('token-local'));
    $prestamo = Mail::to($destino->getEmailForPasswordReset())->send(new RecordatorioDevolucionMailable('vencido', '1', '2026-01-01'));
    $deposito = $canal->send($destino, new CodigoQrDisponibleNotification('1', 'DEP-1', 'QR-1', 'Depósito'));

    foreach ([$acceso, $prestamo, $deposito] as $correo) {
        $remitente = $correo->getOriginalMessage()->getFrom();
        expect($remitente)->toHaveCount(1)
            ->and($remitente[0]->getName())->toBe('Laboratorio de Invertebrados')
            ->and($remitente[0]->getAddress())->toBe('laboratorio@example.invalid');
    }
    expect($deposito->getOriginalMessage()->getAttachments())->toHaveCount(1);
});

test('administración muestra el remitente efectivo y evita editar el nombre anterior', function () {
    view()->share('errors', new ViewErrorBag);
    $html = view('livewire.administracion.configuracion-sistema', ['configuracionGuardada' => true])->render();
    expect($html)->toMatch('/<input\b(?=[^>]*\breadonly\b)[^>]*value="Laboratorio de Invertebrados"/')
        ->not->toContain('wire:model="fromName"');

    Schema::shouldReceive('getColumns')->with('usuarios.configuracion_correo')->andReturn([
        ['name' => 'from_name'], ['name' => 'from_address'],
    ]);
    $columnas = app(TablasCatalogoDatos::class)->columnas(['sistema', 'usuarios.configuracion_correo']);
    expect($columnas)->toHaveKey('from_address')->not->toHaveKey('from_name');
});
