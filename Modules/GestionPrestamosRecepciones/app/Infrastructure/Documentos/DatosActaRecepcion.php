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

    public function predeterminados(ConsultarDetalleRecepcionOutput $recepcion, ?array $borrador = null): array
    {
        if ($recepcion->actaFirmada && $borrador !== null) {
            return $borrador;
        }
        return $this->paraSolicitud($recepcion, SolicitudDepositoEloquentModel::findOrFail($recepcion->solicitudId), $borrador);
    }

    public function paraSolicitud(ConsultarDetalleRecepcionOutput $recepcion, SolicitudDepositoEloquentModel $solicitud, ?array $borrador = null): array
    {
        $representante = RepresentanteSolicitud::de($solicitud);
        if ($borrador !== null) {
            // Corregir la precarga antigua sin deshacer las ediciones de Curaduría.
            $perfil = $this->usuarios->obtenerDatosDepositante($recepcion->investigadorId);
            if (blank($borrador['destinatario'] ?? null)
                || ($perfil && $borrador['destinatario'] === $perfil->nombre && ($borrador['cargo'] ?? '') === ($perfil->cargo ?? ''))) {
                $borrador['destinatario'] = $representante->nombre;
                $borrador['cargo'] = $representante->cargo;
            }

            return $borrador;
        }
        $recoleccion = $recepcion->nroPermisoRecoleccion ?: '—';
        $movilizacion = $recepcion->nroPermisoMovilizacion ?: '—';
        $modalidad = $recepcion->tipoTramite === 'Donación'
            ? 'confirmo la recepción en calidad de donación del material biológico abajo indicado, para su incorporación definitiva a las colecciones del Museo de Historia Natural “Gustavo Orcés V.”, Departamento de Biología, Escuela Politécnica Nacional (MEPN).'
            : 'confirmo la recepción del material biológico abajo indicado, el cual será depositado en las colecciones temporales del Laboratorio de Invertebrados, Departamento de Biología, Escuela Politécnica Nacional (MEPN).';

        return [
            'destinatario' => $representante->nombre,
            'cargo' => $representante->cargo,
            'institucion' => $solicitud->solicitud_institucion ?? '',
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
