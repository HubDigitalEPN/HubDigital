<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Repositories;

use Modules\GestionPrestamosRecepciones\Domain\Entities\MatrizEspecies;
use Modules\GestionPrestamosRecepciones\Domain\Entities\RegistroEspecimen;
use Modules\GestionPrestamosRecepciones\Domain\Repositories\MatrizEspeciesRepositoryInterface;
use Modules\GestionPrestamosRecepciones\Domain\Services\EsquemaMatriz;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\EstadoMatrizEspecies;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\EstadoRegistroEspecimen;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\MatrizEspeciesId;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\RegistroEspecimenId;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\TipoTramite;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\MatrizEspeciesEloquentModel;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\RegistroEspecimenEloquentModel;

/**
 * Implementación Eloquent del repositorio de matrices de especies.
 *
 * Persiste y recupera el agregado {@see MatrizEspecies} y sus registros de especímenes individuales.
 */
final class EloquentMatrizEspeciesRepository implements MatrizEspeciesRepositoryInterface
{
    /**
     * Genera un nuevo identificador único para una matriz.
     */
    public function nextIdentity(): MatrizEspeciesId
    {
        return MatrizEspeciesId::generate();
    }

    /**
     * Persiste la matriz de especies y sus registros en la base de datos.
     */
    public function guardar(MatrizEspecies $matriz): void
    {
        $now = now()->toDateTimeString();

        MatrizEspeciesEloquentModel::upsert(
            [[
                'id' => (string) $matriz->id(),
                'solicitud_id' => $matriz->solicitudId(),
                'tipo_tramite' => $matriz->tipoTramite(),
                'estado' => $matriz->estado()->value,
                'campos_dwc_presentes' => json_encode($matriz->camposDwCPresentes()),
                'identificacion_original_conservada' => $matriz->identificacionOriginalConservada(),
                'updated_at' => $now,
                'created_at' => $now,
            ]],
            ['id'],
            ['solicitud_id', 'tipo_tramite', 'estado', 'campos_dwc_presentes', 'identificacion_original_conservada', 'updated_at'],
        );

        $rows = [];
        $idsActuales = [];

        foreach ($matriz->registros() as $registroId => $registro) {
            $rows[] = [
                'id' => $registroId,
                'matriz_id' => (string) $matriz->id(),
                'nombre_cientifico' => $registro->nombreCientifico(),
                'nombre_corregido' => $registro->nombreCorregido(),
                'estado' => $registro->estado()->value,
                'no_catalogado' => $registro->esNoCatalogado(),
                'motivo_justificacion' => $registro->motivoJustificacion(),
                'comentario_justificacion' => $registro->comentarioJustificacion(),
                'datos_dwc' => json_encode($registro->datosDwC()) ?: null,
                'normalizaciones' => json_encode($registro->normalizaciones()) ?: null,
                'correcciones_curatoriales' => json_encode($registro->correccionesCuratoriales()) ?: null,
                'updated_at' => $now,
                'created_at' => $now,
            ];
            $idsActuales[] = $registroId;
        }

        if ($rows !== []) {
            RegistroEspecimenEloquentModel::upsert(
                $rows,
                ['id'],
                ['nombre_cientifico', 'nombre_corregido', 'estado', 'no_catalogado', 'motivo_justificacion', 'comentario_justificacion', 'datos_dwc', 'normalizaciones', 'correcciones_curatoriales', 'updated_at'],
            );
        }

        RegistroEspecimenEloquentModel::where('matriz_id', (string) $matriz->id())
            ->whereNotIn('id', $idsActuales)
            ->delete();
    }

    /**
     * Busca una matriz de especies por su identificador único.
     */
    public function buscarPorId(MatrizEspeciesId $matrizId): ?MatrizEspecies
    {
        $model = MatrizEspeciesEloquentModel::with('registros')->find((string) $matrizId);

        if ($model === null) {
            return null;
        }

        return $this->reconstituir($model);
    }

    public function buscarDuplicadoEnOtraMatriz(MatrizEspecies $matriz): ?string
    {
        $huellas = $matriz->huellasDeOrigen();
        if ($huellas === []) {
            return null;
        }

        // La fila de la solicitud solo protege el mismo expediente. Serializar el
        // cotejo y la escritura impide que dos expedientes ingresen la misma fila.
        $conexion = (new RegistroEspecimenEloquentModel)->getConnection();
        if ($conexion->getDriverName() === 'pgsql') {
            $conexion->selectOne("select pg_advisory_xact_lock(hashtext('recepciones.importar_dwc'))");
        }

        // Filtrar en bloque por el código de campo. La decisión se toma comparando
        // todos los datos de origen, incluidos los casos en que no hay código.
        $codigos = [];
        foreach ($matriz->registros() as $registro) {
            $codigos[] = EsquemaMatriz::valorComparable($registro->datosDwC()['recordNumber'] ?? '');
        }
        $columna = $conexion->getQueryGrammar()->wrap('datos_dwc->recordNumber');
        if ($conexion->getDriverName() === 'pgsql') {
            $columna = "regexp_replace(replace({$columna}, chr(65279), ''), '[[:space:]]+', ' ', 'g')";
        }
        $candidatos = RegistroEspecimenEloquentModel::query()
            ->select('datos_dwc')
            ->where('matriz_id', '<>', (string) $matriz->id())
            ->whereIn($conexion->raw("lower(trim(coalesce({$columna}, '')))"), array_unique($codigos))
            ->cursor();
        foreach ($candidatos as $candidato) {
            $huella = EsquemaMatriz::huellaDeOrigen($candidato->datos_dwc ?? []);
            if (isset($huellas[$huella])) {
                return $huellas[$huella];
            }
        }

        return null;
    }

    /**
     * Busca la matriz de especies asociada a una solicitud (préstamo o depósito).
     */
    public function buscarPorSolicitudId(string $solicitudId): ?MatrizEspecies
    {
        $model = MatrizEspeciesEloquentModel::with('registros')
            ->where('solicitud_id', $solicitudId)
            ->first();

        if ($model === null) {
            return null;
        }

        return $this->reconstituir($model);
    }

    /**
     * Reconstituye la entidad de dominio a partir del modelo Eloquent.
     */
    private function reconstituir(MatrizEspeciesEloquentModel $model): MatrizEspecies
    {
        $registros = [];

        foreach ($model->registros as $regModel) {
            $registros[$regModel->id] = RegistroEspecimen::reconstituir(
                id: RegistroEspecimenId::from($regModel->id),
                nombreCientifico: $regModel->nombre_cientifico,
                nombreCorregido: $regModel->nombre_corregido,
                estado: EstadoRegistroEspecimen::from($regModel->estado),
                noCatalogado: (bool) $regModel->no_catalogado,
                motivoJustificacion: $regModel->motivo_justificacion,
                datosDwC: $regModel->datos_dwc ?? [],
                normalizaciones: $regModel->normalizaciones ?? [],
                comentarioJustificacion: $regModel->comentario_justificacion,
                correccionesCuratoriales: $regModel->correcciones_curatoriales ?? [],
            );
        }

        return MatrizEspecies::reconstituir(
            id: MatrizEspeciesId::from($model->id),
            solicitudId: $model->solicitud_id,
            tipoTramite: TipoTramite::from($model->tipo_tramite),
            estado: EstadoMatrizEspecies::from($model->estado),
            camposDwCPresentes: $model->campos_dwc_presentes ?? [],
            registros: $registros,
            identificacionOriginalConservada: (bool) $model->identificacion_original_conservada,
        );
    }
}
