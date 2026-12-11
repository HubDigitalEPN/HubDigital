<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Infrastructure\Notifications;

use App\Notifications\CanalesCampana;
use App\Notifications\MensajeCorreo;
use App\Support\MensajesSistema;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

final class EstadoEntregaNotification extends Notification implements ShouldQueue
{
    use CanalesCampana;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(
        public string $solicitudId,
        public string $titulo,
        public string $motivo,
        public ?string $ruta = null,
    ) {}

    public function via(object $notifiable): array
    {
        return $this->canalesCampana($notifiable);
    }

    public function toMail(object $notifiable): MensajeCorreo
    {
        $textos = app(MensajesSistema::class);
        $datos = $this->toArray($notifiable);

        return (new MensajeCorreo())
            ->subject($textos->texto('correo-depositos.estado.asunto', ['titulo' => $this->titulo]))
            ->line($textos->texto('correo-depositos.estado.cuerpo', ['mensaje' => $datos['mensaje']]))
            ->action('Abrir expediente', $datos['url']);
    }

    public function toArray(object $notifiable): array
    {
        return ['tipo' => 'estado_entrega', 'solicitudId' => $this->solicitudId,
            'mensaje' => $this->titulo.'. '.$this->motivo,
            'url' => route($this->ruta ?? 'prestamos.investigador.deposito.detalle', $this->solicitudId)];
    }
}
