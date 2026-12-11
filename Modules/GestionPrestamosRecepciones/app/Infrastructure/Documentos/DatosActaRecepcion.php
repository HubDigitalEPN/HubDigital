<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Infrastructure\Documentos;

use Modules\GestionPrestamosRecepciones\Application\Ports\UsuarioNombrePort;
use Modules\GestionPrestamosRecepciones\Application\UseCases\ConsultarDetalleRecepcion\ConsultarDetalleRecepcionOutput;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\SolicitudDepositoEloquentModel;

final readonly class DatosActaRecepcion
{
    public const NOTA = 'El MEPN se reserva el derecho de ingresar a la colección principal únicamente especímenes en perfecto estado de conservación y con valor científico.';

    public function __construct(private UsuarioNombrePort $usuarios) {}

    public function predeterminados(ConsultarDetalleRecepcionOutput $recepcion): array
    {
        $solicitud = SolicitudDepositoEloquentModel::findOrFail($recepcion->solicitudId);
        $depositante = $this->usuarios->obtenerDatosDepositante($recepcion->investigadorId);
        $recoleccion = $recepcion->nroPermisoRecoleccion ?: '—';
        $movilizacion = $recepcion->nroPermisoMovilizacion ?: '—';
        $modalidad = $recepcion->tipoTramite === 'Donación'
            ? 'confirmo la recepción en calidad de donación del material biológico abajo indicado, para su incorporación definitiva a las colecciones del Museo de Historia Natural “Gustavo Orcés V.”, Departamento de Biología, Escuela Politécnica Nacional (MEPN).'
            : 'confirmo la recepción del material biológico abajo indicado, el cual será depositado en las colecciones temporales del Laboratorio de Invertebrados, Departamento de Biología, Escuela Politécnica Nacional (MEPN).';

        return [
            'destinatario' => $depositante?->nombre ?? $solicitud->solicitud_nombre_permiso ?? '',
            'cargo' => $depositante?->cargo ?? $solicitud->solicitud_cargo ?? '',
            'institucion' => $depositante?->institucion ?? $solicitud->solicitud_institucion ?? '',
            'introduccion' => "Toda vez revisada la documentación requerida para el ingreso de especímenes, incluyendo autorización de investigación ({$recoleccion}) y movilización ({$movilizacion}), ".$modalidad,
            'proyecto' => $solicitud->solicitud_proyecto ?? '',
            'grupo' => $recepcion->grupoAnimal ?? '',
            'especimenes' => $recepcion->nroIndividuos ?? '',
            'morfoespecies' => $recepcion->nroMorfoespecies ?? '',
            'lotes' => $recepcion->nroLotes ?? '',
            'provincia' => $solicitud->provincia_origen ?? '',
            'localidad' => $recepcion->localidad ?? '',
            'nota' => self::NOTA,
        ];
    }
}
