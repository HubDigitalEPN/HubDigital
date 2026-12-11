<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Infrastructure\Services;

use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\SolicitudDepositoEloquentModel as Solicitud;

/** Lectura común de capacidades; el estado documental y los documentos históricos se conservan. */
final readonly class FlujoIngresoDeposito
{
    public function __construct(private Solicitud $solicitud) {}

    public function cerrado(): bool
    {
        return $this->solicitud->recepcionLote?->firmada_en !== null && filled($this->solicitud->recepcionLote?->acta_firmada_ruta);
    }

    public function puedeRecibir(): bool
    {
        return $this->solicitud->estado === 'Aprobada Documentalmente'
            && filled($this->solicitud->codigo_qr)
            && ! $this->solicitud->recepcion_qr_en
            && ! $this->solicitud->recepcion_qr_rechazada_en
            && ! $this->solicitud->recepcionLote;
    }

    public function puedeValidarContenido(): bool
    {
        return $this->solicitud->estado === 'Aprobada Documentalmente'
            && $this->solicitud->recepcion_qr_en !== null
            && ! $this->solicitud->recepcion_qr_rechazada_en
            && ! $this->solicitud->contenido_validado_en && ! $this->cerrado();
    }

    public function discrepaContenido(): bool
    {
        if (! $this->puedeValidarContenido()) {
            return false;
        }

        $ultimo = collect($this->solicitud->historial_entregas)->last(fn (array $evento): bool => in_array(
            $evento['decision'], ['recibida', 'recibida_parcial', 'discrepancia_de_contenido'], true,
        ));

        return ($ultimo['decision'] ?? null) === 'discrepancia_de_contenido';
    }

    public function puedeCoordinarEntrega(): bool
    {
        return $this->puedeRecibir() || $this->discrepaContenido();
    }

    public function puedeRecibirNuevaEntrega(): bool
    {
        $ultimo = collect($this->solicitud->historial_entregas)->last(fn (array $evento): bool => in_array(
            $evento['decision'], ['entrega_anunciada', 'discrepancia_de_contenido'], true,
        ));

        return $this->discrepaContenido() && ($ultimo['decision'] ?? null) === 'entrega_anunciada';
    }

    public function etiquetaEntrega(): string
    {
        return match ($this->solicitud->entrega_estado) {
            'confirmada' => 'Entrega confirmada',
            'alternativa' => 'Fecha alternativa propuesta',
            default => 'Entrega anunciada',
        };
    }

    public function etiqueta(): string
    {
        if ($this->solicitud->estado !== 'Aprobada Documentalmente') {
            return $this->solicitud->estado;
        }
        if ($this->cerrado()) {
            return 'Finalizada · acta firmada';
        }
        if ($this->solicitud->recepcion_qr_rechazada_en) {
            return 'Entrega no recibida · pendiente de Curaduría';
        }
        if ($this->solicitud->contenido_validado_en) {
            return 'Recibida y validada';
        }
        if ($this->solicitud->recepcion_qr_en) {
            return 'Recibida · pendiente de validar contenido';
        }

        return $this->solicitud->estado;
    }
}
