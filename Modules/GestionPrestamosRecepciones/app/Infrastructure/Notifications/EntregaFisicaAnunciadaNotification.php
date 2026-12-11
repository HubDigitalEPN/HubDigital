<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Infrastructure\Notifications;

use App\Notifications\MensajeCorreo;
use App\Support\MensajesSistema;
use Illuminate\Notifications\Notification;
use Modules\GestionPrestamosRecepciones\Presentation\Support\FechaEcuador;

/** Aviso interno de que un consultor anunció una entrega física aprobada. */
final class EntregaFisicaAnunciadaNotification extends Notification implements \Illuminate\Contracts\Queue\ShouldQueue
{
    use \App\Notifications\CanalesCampana;
    public function __construct(
        private readonly string $solicitudId,
        private readonly ?string $numero,
        private readonly mixed $programadaPara,
        private readonly ?string $nota = null,
        private readonly ?int $frascos = null,
        private readonly bool $confirmada = false,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $this->canalesCampana($notifiable);
    }

    public function toMail(object $notifiable): MensajeCorreo
    {
        $datos = $this->toArray($notifiable);
        $textos = app(MensajesSistema::class);

        return (new MensajeCorreo())
            ->subject($textos->texto('correo-depositos.anuncio.asunto', ['numero' => $this->numero ?? 'el depósito']))
            ->line($textos->texto('correo-depositos.anuncio.cuerpo', ['mensaje' => $datos['mensaje']]))
            ->action('Abrir recepción', $datos['url']);
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $fecha = FechaEcuador::formatear($this->programadaPara, vacio: 'fecha por confirmar');
        $estado = $this->confirmada ? 'El depositante confirmó' : 'El depositante anunció';
        $mensaje = $estado.' la entrega del lote '.($this->numero ?? '').' para '.$fecha.' (hora de Ecuador).';
        if ($this->frascos !== null) {
            $mensaje .= ' Frascos previstos: '.$this->frascos.'.';
        }
        if (filled($this->nota)) {
            $mensaje .= ' Nota: '.$this->nota;
        }

        return [
            'tipo' => 'entrega_fisica_anunciada',
            'solicitudId' => $this->solicitudId,
            'mensaje' => $mensaje,
            'url' => route('prestamos.receptor.deposito.recepcion', $this->solicitudId),
            'icono' => 'truck',
            'accion' => 'Abrir recepción',
            'prioridad' => 'media',
        ];
    }
}
