<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Infrastructure\Services;

use App\Enums\RolUsuario;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\GestionPrestamosRecepciones\Infrastructure\Notifications\ActaRecepcionFirmadaNotification;
use Modules\GestionPrestamosRecepciones\Infrastructure\Notifications\EstadoEntregaNotification;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\RecepcionLoteEloquentModel;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\SolicitudDepositoEloquentModel;
use Modules\GestionPrestamosRecepciones\Infrastructure\Storage\AlmacenamientoDepositos;

final readonly class EnvioActaRecepcion
{
    public function __construct(private AlmacenamientoDepositos $almacenamiento) {}

    public function enviar(string $id, User $curador): void
    {
        abort_unless($curador->rolActivo() === RolUsuario::CURADOR, 403);
        DB::transaction(function () use ($id, $curador): void {
            $lote = RecepcionLoteEloquentModel::query()->where('solicitud_deposito_id', $id)->lockForUpdate()->firstOrFail();
            abort_unless($lote->firmada_en && filled($lote->acta_firmada_ruta), 409, 'Primero firma el acta.');
            if ($lote->acta_enviada_en || ! $lote->acta_envio_pendiente_en) {
                return;
            }
            abort_unless($this->almacenamiento->existe($lote->acta_firmada_ruta), 409, 'El archivo firmado no está disponible.');
            $solicitud = SolicitudDepositoEloquentModel::findOrFail($id);
            $depositante = User::findOrFail($solicitud->investigador_id);

            // La cola de base de datos y la constancia de envío se escriben juntas.
            $depositante->notify((new ActaRecepcionFirmadaNotification($id, $solicitud->numero))->onConnection('database')->beforeCommit());
            $curador->notify((new EstadoEntregaNotification($id, 'Acta enviada al depositante',
                'Expediente '.$solicitud->numero.'. El acta firmada ya está disponible.',
                'prestamos.curador.deposito.acta'))->onConnection('database')->beforeCommit());
            $lote->forceFill(['acta_enviada_en' => now(), 'acta_enviada_por' => $curador->id])->save();
        });
    }
}
