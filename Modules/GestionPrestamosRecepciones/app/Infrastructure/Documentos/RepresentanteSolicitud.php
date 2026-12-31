<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Infrastructure\Documentos;

use Modules\GestionPrestamosRecepciones\Domain\Services\AnalizadorDocumentoAmbiental;
use Modules\GestionPrestamosRecepciones\Domain\Services\RepresentanteDocumento;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\SolicitudDepositoEloquentModel as Solicitud;

/** Datos de la persona representada en el expediente, independientes de la sesión. */
final readonly class RepresentanteSolicitud
{
    private function __construct(public string $nombre, public string $cargo) {}

    /** El oficio firmado conserva su identidad. Una corrección sin firma puede tener adjuntos ya leídos. */
    public static function paraOficio(Solicitud $solicitud): Solicitud
    {
        if ($solicitud->solicitud_firmada_en !== null || filled($solicitud->solicitud_firmada_ruta)
            || $solicitud->extraccion_estado !== 'completada') {
            return $solicitud;
        }
        $persona = self::de($solicitud);
        if ($persona->nombre === '' || $persona->cargo === ''
            || ($persona->nombre === $solicitud->solicitud_nombre_permiso && $persona->cargo === $solicitud->solicitud_cargo)) {
            return $solicitud;
        }

        $oficio = clone $solicitud;
        // No asignar una cédula o un pasaporte a otra persona al reabrir el oficio.
        if ($solicitud->solicitud_tipo_identificacion !== 'ruc'
            && mb_strtolower($persona->nombre) !== mb_strtolower(trim((string) $solicitud->solicitud_nombre_permiso))) {
            $oficio->solicitud_cedula = null;
        }
        $oficio->solicitud_nombre_permiso = $persona->nombre;
        $oficio->solicitud_cargo = $persona->cargo;

        return $oficio;
    }

    public static function de(Solicitud $solicitud): self
    {
        $declarado = new self(trim((string) $solicitud->solicitud_nombre_permiso), trim((string) $solicitud->solicitud_cargo));
        $metadatos = $solicitud->extraccion_metadatos ?? [];
        $archivos = $solicitud->documentos_cargados ?? [];
        // Al reemplazar un adjunto se conserva el historial mientras se vuelve a leer.
        if (($metadatos['validacion_contenido']['autocompletado_habilitado'] ?? true) !== true
            || ($solicitud->extraccion_estado !== 'completada'
                && ($solicitud->extraccion_estado !== null || $archivos !== [] || $metadatos !== []))) {
            return $declarado;
        }

        $candidatos = [];
        $documentos = $metadatos['documentos'] ?? [];
        $fuenteNombre = $metadatos['campos']['nombreInvestigador']['fuente'] ?? null;
        $nombreVigente = $documentos === [];
        foreach ($documentos as $casilla => $documento) {
            if (! is_array($documento) || ($archivos !== [] && ! isset($archivos[$casilla]))
                || ($documento['contenido_compatible_con_casilla'] ?? true) !== true) {
                continue;
            }
            $analisis = $documento['analisis'] ?? [];
            $tipo = $analisis['tipo_detectado'] ?? null;
            if (in_array($tipo, [AnalizadorDocumentoAmbiental::AUTORIZACION_RECOLECCION, AnalizadorDocumentoAmbiental::GUIA_MOVILIZACION], true)
                && ! ($documento['contenido_autocompletable'] ?? false)) {
                continue;
            }
            if ($fuenteNombre === $casilla && ! ($metadatos['campos']['nombreInvestigador']['bloqueado_por_expediente'] ?? false)) {
                $nombreVigente = true;
            }
            $persona = $documento['representante'] ?? null;
            // En expedientes anteriores el fragmento puede conservar el nombre y su cargo.
            if (! array_key_exists('representante', $documento)) {
                $persona = RepresentanteDocumento::leer((string) ($analisis['evidencias_campos']['titular']['fragmento'] ?? ''));
            }
            if (filled($persona['nombre'] ?? null) && filled($persona['cargo'] ?? null)) {
                $prioridad = $tipo === AnalizadorDocumentoAmbiental::GUIA_MOVILIZACION ? 1 : 0;
                $candidatos[$prioridad][] = new self(trim($persona['nombre']), trim($persona['cargo']));
            }
        }
        $preferidos = $candidatos[0] ?? $candidatos[1] ?? [];
        if ($preferidos !== []) {
            foreach ($preferidos as $persona) {
                if (mb_strtolower($persona->nombre) !== mb_strtolower($preferidos[0]->nombre)
                    || mb_strtolower($persona->cargo) !== mb_strtolower($preferidos[0]->cargo)) {
                    return $declarado;
                }
            }

            return $preferidos[0];
        }

        $nombre = trim((string) $solicitud->nombre_investigador_documento);
        if (! $nombreVigente || ! RepresentanteDocumento::esNombre($nombre)) {
            return $declarado;
        }
        // Una lectura parcial nunca hereda el cargo de otra persona.
        return new self($nombre, mb_strtolower($nombre) === mb_strtolower($declarado->nombre) ? $declarado->cargo : '');
    }
}
