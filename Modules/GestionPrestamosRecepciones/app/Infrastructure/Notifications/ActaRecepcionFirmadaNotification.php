<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Infrastructure\Notifications;

use App\Notifications\MensajeCorreo as MailMessage;
use App\Support\MensajesSistema;
use Illuminate\Notifications\Notification;

/**
 * Notifica al depositante que el Acta de Recepción, firmada electrónicamente por el
 * curador, ya está disponible para descargar. Se envía por correo y por el portal
 * (campana).
 */
final class ActaRecepcionFirmadaNotification extends Notification implements \Illuminate\Contracts\Queue\ShouldQueue
{
    use \App\Notifications\CanalesCampana;
    public function __construct(
        public readonly string $solicitudId,
        public readonly ?string $numero,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->canalesCampana($notifiable);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(app(MensajesSistema::class)->texto('correo-depositos.acta.asunto'))
            ->view('gestionprestamosrecepciones::mails.acta-recepcion-firmada', [
                'numero' => $this->numero,
                'mensaje' => app(MensajesSistema::class)->texto('correo-depositos.acta.cuerpo'),
                'url' => route('prestamos.investigador.deposito.detalle', $this->solicitudId),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'tipo' => 'acta_recepcion_firmada',
            'solicitudId' => $this->solicitudId,
            'numero' => $this->numero,
            'mensaje' => 'El acta de recepción de tu depósito '.($this->numero ?? '').' fue firmada y validada; el lote ya puede ingresar a la colección.',
            'url' => route('prestamos.investigador.deposito.detalle', $this->solicitudId),
            'icono' => 'shield-check',
        ];
    }
}
