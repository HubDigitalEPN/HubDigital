<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Infrastructure\Services;

use App\Enums\RolUsuario;
use App\Models\User;
use App\Support\AccesoMenu;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\GestionPrestamosRecepciones\Infrastructure\Notifications\EntregaFisicaAnunciadaNotification;
use Modules\GestionPrestamosRecepciones\Infrastructure\Notifications\EstadoEntregaNotification;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\SolicitudDepositoEloquentModel as Solicitud;
use Modules\GestionPrestamosRecepciones\Presentation\Support\FechaEcuador;

final class ProgramacionEntregaDeposito
{
    public function anunciar(string $id, User $depositante, string $fecha, int $frascos, ?string $nota): void
    {
        DB::transaction(function () use ($id, $depositante, $fecha, $frascos, $nota): void {
            $solicitud = $this->solicitud($id);
            abort_unless($solicitud->investigador_id === (string) $depositante->id, 403);
            $solicitud->update([
                'entrega_programada_para' => $this->fecha($fecha),
                'entrega_notificada_en' => now(),
                'entrega_estado' => 'propuesta',
                'entrega_frascos' => $frascos,
                'entrega_nota' => $nota,
            ]);
            $solicitud->registrarEventoEntrega('entrega_anunciada', (string) $depositante->id, $nota ?? '', [
                'fecha_entrega' => $solicitud->entrega_programada_para->toIso8601String(),
                'frascos_previstos' => $frascos,
            ]);
            $this->avisarRecepcion($solicitud);
        });
    }

    public function responder(string $id, User $tecnico, ?string $alternativa): void
    {
        abort_unless(app(AccesoMenu::class)->permite('prestamos.receptor.depositos', 'recibir', $tecnico), 403);
        DB::transaction(function () use ($id, $tecnico, $alternativa): void {
            $solicitud = $this->solicitud($id);
            abort_unless($solicitud->entrega_programada_para && in_array($solicitud->entrega_estado, [null, 'propuesta'], true), 409);
            if ($alternativa !== null) {
                $solicitud->entrega_programada_para = $this->fecha($alternativa);
            }
            $solicitud->entrega_estado = $alternativa === null ? 'confirmada' : 'alternativa';
            $solicitud->save();
            $titulo = $alternativa === null ? 'Entrega confirmada' : 'Fecha alternativa de entrega';
            $detalle = FechaEcuador::formatear($solicitud->entrega_programada_para).' (hora de Ecuador)';
            $solicitud->registrarEventoEntrega('entrega_'.$solicitud->entrega_estado, (string) $tecnico->id, $detalle);
            User::find($solicitud->investigador_id)?->notify(new EstadoEntregaNotification($id, $titulo, $detalle));
        });
    }

    public function confirmarAlternativa(string $id, User $depositante): void
    {
        DB::transaction(function () use ($id, $depositante): void {
            $solicitud = $this->solicitud($id);
            abort_unless($solicitud->investigador_id === (string) $depositante->id, 403);
            abort_unless($solicitud->entrega_estado === 'alternativa' && $solicitud->entrega_programada_para?->isFuture(), 409);
            $solicitud->update(['entrega_estado' => 'confirmada']);
            $solicitud->registrarEventoEntrega('entrega_confirmada', (string) $depositante->id,
                FechaEcuador::formatear($solicitud->entrega_programada_para));
            $this->avisarRecepcion($solicitud);
        });
    }

    private function fecha(string $valor): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $valor, FechaEcuador::ZONA)->utc();
    }

    private function solicitud(string $id): Solicitud
    {
        $solicitud = Solicitud::lockForUpdate()->findOrFail($id);
        abort_unless($solicitud->flujoIngreso()->puedeCoordinarEntrega(), 409, 'Este expediente ya no admite coordinar una entrega.');

        return $solicitud;
    }

    private function avisarRecepcion(Solicitud $solicitud): void
    {
        $receptores = User::query()->whereHas('roles', fn ($roles) => $roles->whereIn('rol',
            RolUsuario::codigosPersistidos(RolUsuario::RECEPTOR, RolUsuario::CURADOR),
        ))->get();
        Notification::send($receptores, new EntregaFisicaAnunciadaNotification(
            $solicitud->id, $solicitud->numero, $solicitud->entrega_programada_para,
            $solicitud->entrega_nota, $solicitud->entrega_frascos, $solicitud->entrega_estado === 'confirmada',
        ));
    }
}
