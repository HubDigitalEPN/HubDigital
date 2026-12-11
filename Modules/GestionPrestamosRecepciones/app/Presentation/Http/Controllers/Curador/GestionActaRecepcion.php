<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Presentation\Http\Controllers\Curador;

use App\Enums\RolUsuario;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\GestionPrestamosRecepciones\Application\Ports\UsuarioNombrePort;
use Modules\GestionPrestamosRecepciones\Application\Ports\OriginalActaRecepcionPort;
use Modules\GestionPrestamosRecepciones\Application\UseCases\ConsultarDetalleRecepcion\ConsultarDetalleRecepcionHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\ConsultarDetalleRecepcion\ConsultarDetalleRecepcionInput;
use Modules\GestionPrestamosRecepciones\Application\UseCases\GenerarActaRecepcion\GenerarActaRecepcionHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\GenerarActaRecepcion\GenerarActaRecepcionInput;
use Modules\GestionPrestamosRecepciones\Infrastructure\Documentos\DatosActaRecepcion;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\RecepcionLoteEloquentModel;
use Modules\GestionPrestamosRecepciones\Infrastructure\Services\EnvioActaRecepcion;

#[Layout('layouts.app', params: ['title' => 'Acta final de recepción'])]
final class GestionActaRecepcion extends Component
{
    #[Locked] public string $id;

    #[Locked] public int $versionBorrador = 0;

    public array $borrador = [];

    public function boot(): void
    {
        abort_unless(auth()->user()?->rolActivo() === RolUsuario::CURADOR, 403);
    }

    public function mount(string $id, ConsultarDetalleRecepcionHandler $consultar, DatosActaRecepcion $datos): void
    {
        $this->id = $id;
        $recepcion = $consultar->handle(new ConsultarDetalleRecepcionInput($id));
        abort_if($recepcion === null, 404);
        $lote = RecepcionLoteEloquentModel::query()->where('solicitud_deposito_id', $id)->first();
        $this->versionBorrador = (int) $lote?->acta_original_version;
        $this->borrador = $lote?->acta_borrador ?? $datos->predeterminados($recepcion);
    }

    public function generar(
        GenerarActaRecepcionHandler $handler,
        ConsultarDetalleRecepcionHandler $consultar,
        OriginalActaRecepcionPort $originales,
    ): void
    {
        $datos = $this->validate([
            'borrador.destinatario' => 'required|string|max:255',
            'borrador.cargo' => 'nullable|string|max:255',
            'borrador.institucion' => 'nullable|string|max:255',
            'borrador.introduccion' => 'required|string|max:3000',
            'borrador.proyecto' => 'nullable|string|max:1000',
            'borrador.grupo' => 'nullable|string|max:255',
            'borrador.especimenes' => 'nullable|integer|min:0|max:999999999',
            'borrador.morfoespecies' => 'nullable|integer|min:0|max:999999999',
            'borrador.lotes' => 'nullable|integer|min:0|max:999999999',
            'borrador.provincia' => 'nullable|string|max:255',
            'borrador.localidad' => 'nullable|string|max:500',
            'borrador.nota' => 'required|string|max:1000',
        ])['borrador'];
        $recepcion = $consultar->handle(new ConsultarDetalleRecepcionInput($this->id));
        abort_if($recepcion === null || $recepcion->actaFirmada, 409);
        if (! $recepcion->actaEmitida) {
            $resultado = ($handler)(new GenerarActaRecepcionInput(
                solicitudId: $this->id,
                curadorId: (string) auth()->id(),
            ));
            $recepcion = $consultar->handle(new ConsultarDetalleRecepcionInput($this->id));
            abort_if($recepcion === null || $resultado->ruta === '', 409, 'No fue posible preparar el original oficial del acta.');
        }
        try {
            $original = $originales->materializar($this->id, (string) auth()->id(), $recepcion,
                versionEsperada: $this->versionBorrador, borrador: $datos);
        } catch (\DomainException $error) {
            $this->addError('borrador', $error->getMessage());

            return;
        }
        $this->versionBorrador = $original['version'];
        $this->dispatch('toast', message: 'Versión guardada. Revisa el PDF antes de firmarlo.');
    }

    public function reemitirOriginal(
        int $versionEsperada,
        ConsultarDetalleRecepcionHandler $consultar,
        OriginalActaRecepcionPort $originales,
    ): void {
        $recepcion = $consultar->handle(new ConsultarDetalleRecepcionInput($this->id));
        abort_if($recepcion === null || ! $recepcion->actaEmitida || $recepcion->actaFirmada, 409);
        try {
            $originales->obtenerVerificado($this->id);
            abort(409, 'El original oficial todavía está disponible.');
        } catch (\DomainException) {
            $original = $originales->materializar($this->id, (string) auth()->id(), $recepcion, true, $versionEsperada);
            $this->versionBorrador = $original['version'];
        }
        $this->dispatch('toast', message: 'Se emitió una nueva versión del original. Revísela completa antes de firmar.');
    }

    public function enviarActa(EnvioActaRecepcion $envio): void
    {
        $envio->enviar($this->id, auth()->user());
        $this->dispatch('toast', message: 'Envío del acta registrado.');
    }

    public function render(
        ConsultarDetalleRecepcionHandler $consultar,
        UsuarioNombrePort $usuarios,
        OriginalActaRecepcionPort $originales,
    ): View
    {
        $recepcion = $consultar->handle(new ConsultarDetalleRecepcionInput($this->id));
        abort_if($recepcion === null, 404);
        $lote = RecepcionLoteEloquentModel::query()->where('solicitud_deposito_id', $this->id)->first();

        $original = null;
        if ($recepcion->actaEmitida) {
            try {
                $original = $originales->obtenerVerificado($this->id);
            } catch (\DomainException) {
                // La vista muestra una reemisión explícita únicamente si el error es documental.
            }
        }

        return view('gestionprestamosrecepciones::curador.gestion-acta-recepcion', [
            'recepcion' => $recepcion,
            'depositante' => $usuarios->obtenerNombre($recepcion->investigadorId),
            'receptor' => $recepcion->recibidoPor !== null ? $usuarios->obtenerNombre($recepcion->recibidoPor) : null,
            'originalDisponible' => $original !== null,
            'originalReferencia' => $original['referencia'] ?? null,
            'originalSha256' => $original['sha256'] ?? null,
            'originalVersion' => $original['version'] ?? $originales->versionActual($this->id),
            'actaPendienteEnvio' => $lote?->acta_envio_pendiente_en && ! $lote?->acta_enviada_en,
            'actaEnviadaEn' => $lote?->acta_enviada_en,
        ]);
    }
}
