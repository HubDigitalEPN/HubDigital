<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Presentation\Http\Controllers;

use Illuminate\Http\Response;
use App\Enums\RolUsuario;
use Modules\GestionPrestamosRecepciones\Application\UseCases\ConsultarDetalleRecepcion\ConsultarDetalleRecepcionHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\ConsultarDetalleRecepcion\ConsultarDetalleRecepcionInput;
use Modules\GestionPrestamosRecepciones\Application\Ports\OriginalActaRecepcionPort;
use Modules\GestionPrestamosRecepciones\Infrastructure\Storage\AlmacenamientoDepositos;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\RecepcionLoteEloquentModel;

/** Entrega el acta final al depositante y la version por firmar al curador. */
final class DescargarActaRecepcion
{
    public function __invoke(
        string $id,
        ConsultarDetalleRecepcionHandler $handler,
        AlmacenamientoDepositos $almacenamiento,
        OriginalActaRecepcionPort $originales,
    ): Response {
        $recepcion = $handler->handle(new ConsultarDetalleRecepcionInput($id));
        abort_if($recepcion === null, 404);
        abort_unless($recepcion->actaEmitida, 404);

        $user = auth()->user();
        $esCurador = $user?->rolActivo() === RolUsuario::CURADOR;
        $esDueno = $recepcion->investigadorId === (string) $user?->id;
        abort_unless($esCurador || $esDueno, 403);

        $filename = 'Acta-recepcion-'.$recepcion->numeroSolicitud.'.pdf';
        if ($recepcion->actaFirmada && $recepcion->actaFirmadaRuta !== null
            && $almacenamiento->existe($recepcion->actaFirmadaRuta)) {
            abort_unless($esCurador || RecepcionLoteEloquentModel::query()->where('solicitud_deposito_id', $id)
                ->first()?->actaDisponibleParaDepositante(), 404);
            return response($almacenamiento->obtener($recepcion->actaFirmadaRuta), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => (request()->boolean('descargar') ? 'attachment' : 'inline').'; filename="'.$filename.'"',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        // El depositante no debe recibir una version final aun no firmada.
        abort_if($esDueno && ! $esCurador, 404);

        try {
            $original = $originales->obtenerVerificado($id)['contenido'];
        } catch (\DomainException $exception) {
            abort(409, $exception->getMessage());
        }

        return response($original, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
