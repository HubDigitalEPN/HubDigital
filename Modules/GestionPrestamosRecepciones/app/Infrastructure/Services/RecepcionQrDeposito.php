<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Infrastructure\Services;

use App\Enums\RolUsuario;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\GestionPrestamosRecepciones\Application\UseCases\IniciarRecepcionLote\IniciarRecepcionLoteHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\IniciarRecepcionLote\IniciarRecepcionLoteInput;
use Modules\GestionPrestamosRecepciones\Infrastructure\Notifications\EstadoEntregaNotification;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\SolicitudDepositoEloquentModel as Solicitud;

final class RecepcionQrDeposito
{
    public function decidir(string $id, string $codigo, User $tecnico, bool $aprobar, string $motivo = '', ?int $frascos = null): void
    {
        abort_unless(app(\App\Support\AccesoMenu::class)->permite('prestamos.receptor.depositos', 'recibir', $tecnico), 403);
        DB::transaction(function () use ($id, $codigo, $tecnico, $aprobar, $motivo, $frascos): void {
            $solicitud = Solicitud::lockForUpdate()->findOrFail($id);
            abort_unless(hash_equals((string) $solicitud->codigo_qr, $codigo), 403);
            abort_unless($solicitud->estado === 'Aprobada Documentalmente', 409, 'La aprobación documental de este ingreso no está vigente.');
            abort_if($solicitud->recepcion_qr_rechazada_en, 409, 'La recepción fue rechazada.');
            $reentrega = $solicitud->flujoIngreso()->puedeRecibirNuevaEntrega();
            if ($solicitud->recepcion_qr_en && ! ($reentrega && $aprobar)) {
                abort_unless($aprobar, 409, 'El material ya fue recibido.');

                return;
            }
            abort_unless($solicitud->flujoIngreso()->puedeRecibir() || $reentrega, 409, 'El expediente no admite una nueva recepción.');
            if ($aprobar) {
                $this->recibir($solicitud, $tecnico, $frascos, trim($motivo), $reentrega);
            } else {
                $motivo = trim($motivo);
                if ($motivo === '' || mb_strlen($motivo) > 3000) {
                    throw new \DomainException('Escribe el motivo de rechazo (máximo 3000 caracteres).');
                }
                $solicitud->forceFill([
                    'recepcion_qr_motivo' => $motivo,
                    'recepcion_qr_rechazada_en' => now(), 'recepcion_qr_por' => $tecnico->id,
                ])->save();
                $solicitud->registrarEventoEntrega('no_recibida', (string) $tecnico->id, $motivo);
                User::find($solicitud->investigador_id)?->notify(new EstadoEntregaNotification($id, 'Entrega no recibida', $motivo));
            }
        });
    }

    private function recibir(Solicitud $solicitud, User $tecnico, ?int $frascos, string $observacion, bool $reentrega): void
    {
        $previstos = $solicitud->entrega_frascos;
        if (($previstos !== null && $frascos === null) || ($frascos !== null && ($frascos < 1 || $frascos > 100000))) {
            throw ValidationException::withMessages(['frascosRecibidos' => 'Indica cuántos frascos recibiste.']);
        }
        $diferencia = $previstos !== null && $frascos !== $previstos;
        if (($diferencia && $observacion === '') || mb_strlen($observacion) > 3000) {
            throw ValidationException::withMessages(['observacionRecepcion' => 'Describe la diferencia en una observación de hasta 3000 caracteres.']);
        }
        if (! $reentrega) {
            app(IniciarRecepcionLoteHandler::class)(new IniciarRecepcionLoteInput($solicitud->id, (string) $tecnico->id, desdeQr: true));
        }

        $solicitud->update([
            'recepcion_qr_en' => now(),
            'recepcion_qr_por' => $tecnico->id,
            'entrega_frascos_recibidos' => $frascos,
        ]);
        $titulo = $diferencia ? 'Entrega recibida con diferencia de frascos' : 'Entrega recibida';
        $solicitud->registrarEventoEntrega($diferencia ? 'recibida_parcial' : 'recibida', (string) $tecnico->id, $observacion, [
            'frascos_previstos' => $previstos,
            'frascos_recibidos' => $frascos,
        ]);
        $resumen = match (true) {
            $frascos === null => 'Recepción física del expediente '.$solicitud->numero.'.',
            $previstos === null => 'Frascos recibidos: '.$frascos.'.',
            default => 'Frascos recibidos: '.$frascos.' de '.$previstos.' previstos.',
        };
        $detalle = trim($resumen.' '.$observacion);
        User::find($solicitud->investigador_id)?->notify(new EstadoEntregaNotification($solicitud->id, $titulo, $detalle));
        Notification::send(User::whereHas('roles', fn ($roles) => $roles->whereIn('rol', RolUsuario::codigosPersistidos(RolUsuario::CURADOR)))->get(),
            new EstadoEntregaNotification($solicitud->id, $titulo, $detalle, 'prestamos.curador.deposito.revisar'));
    }

    public function autorizarNuevoIntento(string $id, User $curador, string $motivo): void
    {
        abort_unless($curador->tieneAlgunRol(RolUsuario::CURADOR), 403);
        if (trim($motivo) === '' || mb_strlen($motivo) > 3000) {
            throw new \DomainException('Escribe el motivo de la autorización (máximo 3000 caracteres).');
        }
        DB::transaction(function () use ($id, $curador, $motivo): void {
            $s = Solicitud::lockForUpdate()->findOrFail($id);
            abort_unless($s->estado === 'Aprobada Documentalmente' && $s->recepcion_qr_rechazada_en && ! $s->recepcionLote, 409);
            $s->registrarEventoEntrega('nuevo_intento_autorizado', (string) $curador->id, trim($motivo));
            $s->forceFill(['recepcion_qr_rechazada_en' => null, 'recepcion_qr_por' => null, 'recepcion_qr_motivo' => null])->save();
            User::find($s->investigador_id)?->notify(new EstadoEntregaNotification($id, 'Nuevo intento de entrega autorizado', trim($motivo)));
        });
    }
}
