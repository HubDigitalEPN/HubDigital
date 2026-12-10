<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Infrastructure\Notifications;

use App\Notifications\CanalesCampana;
use App\Notifications\MensajeCorreo;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\TipoTramite;

final class SolicitudEnviadaNotification extends Notification implements ShouldQueue
{
    use CanalesCampana {
        toMail as private correoPredeterminado;
    }

    public function __construct(
        public readonly string $solicitudId,
        public readonly ?string $numero,
        public readonly ?string $tipoTramite = null,
    ) {}

    public function via(object $notifiable): array { return $this->canalesCampana($notifiable); }

    public function toMail(object $notifiable): MailMessage
    {
        if (($this->tipoTramite ?? null) !== TipoTramite::Deposito->value) {
            return $this->correoPredeterminado($notifiable);
        }

        return (new MensajeCorreo)
            ->subject('Solicitud de depósito enviada')
            ->greeting('Hola'.(filled($notifiable->name ?? null) ? ', '.$notifiable->name : '').':')
            ->line('Tu solicitud fue enviada y está pendiente de revisión.')
            ->markdown('gestionprestamosrecepciones::mails.deposito-enviado');
    }

    public function toArray(object $notifiable): array
    {
        return ['tipo' => 'solicitud_enviada', 'solicitudId' => $this->solicitudId, 'numero' => $this->numero,
            'mensaje' => 'Tu solicitud '.($this->numero ?? '').' fue enviada y está pendiente de revisión por el Técnico.',
            'url' => route('prestamos.investigador.deposito.detalle', $this->solicitudId), 'icono' => 'paper-airplane'];
    }
}
