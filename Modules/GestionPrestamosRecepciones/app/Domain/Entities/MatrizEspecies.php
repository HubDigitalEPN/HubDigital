<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Domain\Entities;

use Modules\GestionPrestamosRecepciones\Domain\Events\DomainEvent;
use Modules\GestionPrestamosRecepciones\Domain\Events\HallazgoTaxonomicoJustificado;
use Modules\GestionPrestamosRecepciones\Domain\Events\JustificacionTaxonomicaCambiada;
use Modules\GestionPrestamosRecepciones\Domain\Events\MatrizEspeciesCargada;
use Modules\GestionPrestamosRecepciones\Domain\Events\MatrizValidadaTecnicamente;
use Modules\GestionPrestamosRecepciones\Domain\Events\SugerenciaTaxonomicaAceptada;
use Modules\GestionPrestamosRecepciones\Domain\Events\SugerenciaTaxonomicaRevertida;
use Modules\GestionPrestamosRecepciones\Domain\Exceptions\CamposDwCFaltantesException;
use Modules\GestionPrestamosRecepciones\Domain\Exceptions\CamposObligatoriosVaciosException;
use Modules\GestionPrestamosRecepciones\Domain\Exceptions\RegistroEspecimenNoEncontradoException;
use Modules\GestionPrestamosRecepciones\Domain\Services\EsquemaMatriz;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\EstadoMatrizEspecies;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\EstadoRegistroEspecimen;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\MatrizEspeciesId;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\RegistroEspecimenId;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\TipoTramite;

/**
 * Agregado raíz que representa la matriz de especies de un trámite de depósito o
 * donación: el conjunto de registros de especímenes cargados desde el Excel junto
 * con sus campos Darwin Core (DwC).
 *
 * Orquesta la validación técnica de la matriz y de cada {@see RegistroEspecimen}:
 * valida los campos DwC críticos/recomendados, gestiona las sugerencias de
 * corrección taxonómica (solo en Depósitos), la justificación de hallazgos no
 * catalogados y recalcula su propio estado según el de sus registros. Las
 * donaciones se consideran validadas técnicamente desde su creación.
 *
 * Construir vía {@see self::crear()}; rehidratar vía {@see self::reconstituir()}.
 */
final class MatrizEspecies
{
    // ── Identidad ──────────────────────────────────���─────────────

    private MatrizEspeciesId $id;

    // ── Datos del trámite ────────────────────────────────────────

    private string $solicitudId;

    private TipoTramite $tipoTramite;

    private EstadoMatrizEspecies $estado;

    // ── Campos Darwin Core ───────────────────────────────────────

    /** @var array<string, mixed> */
    private array $camposDwCPresentes;

    // ── Registros de especímenes (entidades locales) ─────────────

    /** @var array<string, RegistroEspecimen> */
    private array $registros = [];

    // ── Flags de comportamiento ──────────────────────────────────

    private bool $identificacionOriginalConservada = false;

    // ── Advertencias de campos recomendados ──────────────────────

    /** @var string[] */
    private array $camposRecomendadosFaltantes = [];

    // ── Cola interna de eventos de dominio ───────────────────────

    /** @var DomainEvent[] */
    private array $events = [];

    // ── Constructor ──────────────────────────────────────────────

    private function __construct() {}

    // ── Factory Method ───────────────────────────────────────────

    /**
     * Crea una matriz nueva para una solicitud. Las donaciones nacen
     * ValidadasTecnicamente (con identificación original conservada); los depósitos
     * nacen Pendientes.
     *
     * @param  array<string, mixed>  $camposDwCPresentes  Cabeceras DwC detectadas en el Excel.
     *
     * @throws \DomainException Si el ID de la solicitud está vacío.
     */
    public static function crear(
        MatrizEspeciesId $id,
        string $solicitudId,
        array $camposDwCPresentes,
        string $tipoTramite,
    ): self {
        if (trim($solicitudId) === '') {
            throw new \DomainException('El ID de la solicitud no puede estar vacío');
        }

        $matriz = new self;
        $matriz->id = $id;
        $matriz->solicitudId = $solicitudId;
        $matriz->camposDwCPresentes = $camposDwCPresentes;
        $matriz->tipoTramite = TipoTramite::from($tipoTramite);

        if ($matriz->tipoTramite->equals(TipoTramite::Donacion)) {
            $matriz->estado = EstadoMatrizEspecies::ValidadaTecnicamente;
            $matriz->identificacionOriginalConservada = true;
        } else {
            $matriz->estado = EstadoMatrizEspecies::Pendiente;
        }

        $matriz->events[] = new MatrizEspeciesCargada(
            matrizId: $id,
            solicitudId: $solicitudId,
            tipoTramite: $tipoTramite,
        );

        return $matriz;
    }

    // ── Métodos de Negocio ───────────────────────────────────────

    /**
     * Valida los campos DwC según su nivel de prioridad.
     *
     * - Críticos: lanza excepción si falta alguno (bloquea la carga).
     * - Recomendados: registra los faltantes como advertencias (no bloquea).
     *
     * @param  string[]  $camposCriticos
     * @param  string[]  $camposRecomendados
     */
    public function validarCamposDwC(array $camposCriticos, array $camposRecomendados): void
    {
        $this->camposRecomendadosFaltantes = array_values(array_filter(
            $camposRecomendados,
            fn (string $campo) => ! array_key_exists($campo, $this->camposDwCPresentes)
        ));

        $criticosFaltantes = array_values(array_filter(
            $camposCriticos,
            fn (string $campo) => ! array_key_exists($campo, $this->camposDwCPresentes)
        ));

        if (! empty($criticosFaltantes)) {
            throw CamposDwCFaltantesException::porCamposFaltantes($criticosFaltantes);
        }
    }

    /**
     * Valida que los campos DwC obligatorios (críticos) presentes como columna no
     * lleguen vacíos en ningún registro. Complementa a {@see validarCamposDwC()},
     * que solo verifica la presencia de la columna, no el contenido de cada celda.
     *
     * Solo evalúa los campos críticos que existen como columna en la matriz; la
     * ausencia total de una columna crítica ya la cubre validarCamposDwC().
     *
     * @param  string[]  $camposCriticos
     *
     * @throws CamposObligatoriosVaciosException Si algún registro tiene un crítico vacío.
     */
    public function validarObligatoriosNoVacios(array $camposCriticos): void
    {
        $criticosPresentes = array_values(array_filter(
            $camposCriticos,
            fn (string $campo) => array_key_exists($campo, $this->camposDwCPresentes)
        ));

        if ($criticosPresentes === []) {
            return;
        }

        $violaciones = [];

        foreach ($this->registros as $registro) {
            $datos = $registro->datosDwC();
            $fila = trim($registro->nombreCientifico()) !== ''
                ? $registro->nombreCientifico()
                : '(sin nombre científico)';

            foreach ($criticosPresentes as $campo) {
                if (EsquemaMatriz::faltaValorObligatorio($datos + ['scientificName' => $registro->nombreCientifico()], $campo)) {
                    $violaciones[] = ['fila' => $fila, 'campo' => $campo];
                }
            }
        }

        if ($violaciones !== []) {
            throw CamposObligatoriosVaciosException::porRegistros($violaciones);
        }
    }

    /**
     * Un lote puede incluir varios taxones y un taxón puede estar en distintos lotes.
     * Sin código solo se comparan filas completas, nunca el nombre por sí solo.
     *
     * @param  list<int>  $filasExcel
     */
    public function validarRegistrosUnicos(array $filasExcel = [], array $nombresPropuestos = []): void
    {
        $vistos = [];
        $i = 0;
        foreach ($this->registros as $id => $registro) {
            $datos = $registro->datosDwC();
            $fila = $filasExcel[$i] ?? ($i + 1);
            $original = $registro->nombreCientifico();
            $efectivo = $nombresPropuestos[$id] ?? $registro->nombreCorregido() ?? $original;
            // Conservar una corrección anterior no debe ocultar una copia de la fila original.
            foreach (array_unique([$original, $efectivo]) as $nombre) {
                $datos['scientificName'] = $nombre;
                $clave = EsquemaMatriz::claveRegistro($datos);
                if (isset($vistos[$clave]) && $vistos[$clave] !== $fila) {
                    $codigo = trim((string) ($datos['recordNumber'] ?? ''));
                    $detalle = $codigo === '' ? 'Se repiten los datos del registro' : "Se repite el taxón {$nombre} en el código de campo {$codigo}";
                    $origen = $filasExcel === [] ? 'los registros' : 'las filas del Excel';
                    throw new \DomainException("Registro duplicado en {$origen} {$vistos[$clave]} y {$fila}. {$detalle}. Corrige la matriz y vuelve a cargarla.");
                }
                $vistos[$clave] = $fila;
            }
            $i++;
        }
    }

    /** @return array<string, string> Huella de cada fila aportada => ID del registro. */
    public function huellasDeOrigen(): array
    {
        $huellas = [];
        foreach ($this->registros as $id => $registro) {
            if ($registro->datosDwC() !== []) {
                $huellas[EsquemaMatriz::huellaDeOrigen($registro->datosDwC())] = $id;
            }
        }

        return $huellas;
    }

    /**
     * Conserva las filas idénticas, incluida su revisión, en el orden del nuevo archivo.
     * Devuelve true cuando tampoco cambió el conjunto de columnas ni se eliminaron filas.
     */
    public function conservarCoincidencias(self $anterior): bool
    {
        if ($anterior->solicitudId !== $this->solicitudId || $anterior->tipoTramite !== $this->tipoTramite) {
            return false;
        }

        $huella = static function (RegistroEspecimen $registro): string {
            $datos = $registro->datosDwC() + ['scientificName' => $registro->nombreCientifico()];
            ksort($datos);

            return hash('sha256', json_encode($datos, JSON_THROW_ON_ERROR));
        };
        $indice = [];
        foreach ($anterior->registros as $id => $registro) {
            $indice[$huella($registro)] = $id;
        }

        $filas = [];
        $sinCambios = count($anterior->registros) === count($this->registros)
            && $anterior->camposDwCPresentes == $this->camposDwCPresentes;
        foreach ($this->registros as $id => $registro) {
            $clave = $huella($registro);
            if (isset($indice[$clave])) {
                $id = $indice[$clave];
                $filas[$id] = $anterior->registros[$id];
                unset($indice[$clave]);
            } else {
                $filas[$id] = $registro;
                $sinCambios = false;
            }
        }
        $this->registros = $filas;
        if (! $sinCambios) {
            $this->recalcularEstadoMatriz();
        }

        return $sinCambios;
    }

    public function incorporarPermisosDelExpediente(?string $recoleccion, ?string $movilizacion): bool
    {
        $recoleccion = trim($recoleccion ?? '') ?: 'No aplica — expediente justificado';
        $movilizacion = trim($movilizacion ?? '') ?: 'No aplica — expediente justificado';
        $cambio = false;
        foreach ($this->registros as $registro) {
            $cambio = $registro->incorporarPermisos($recoleccion, $movilizacion) || $cambio;
        }
        foreach (['researchPermit', 'transportPermit'] as $campo) {
            if (! isset($this->camposDwCPresentes[$campo])) {
                $this->camposDwCPresentes[$campo] = true;
                $cambio = true;
            }
        }

        return $cambio;
    }

    /**
     * Agrega un registro de espécimen a la matriz.
     * Para Donaciones, los registros inician como ValidadoTecnicamente.
     * Para Depósitos, los registros inician como Pendiente.
     *
     * @param  array<string, mixed>  $datosDwC  Registro DwC completo normalizado
     * @param  list<array{campo: string, original: mixed, normalizado: mixed}>  $normalizaciones
     */
    public function agregarRegistroEspecimen(string $nombreCientifico, bool $noCatalogado = false, array $datosDwC = [], array $normalizaciones = []): string
    {
        $estadoInicial = $this->tipoTramite->equals(TipoTramite::Donacion)
            ? EstadoRegistroEspecimen::ValidadoTecnicamente
            : EstadoRegistroEspecimen::Pendiente;

        $registroId = RegistroEspecimenId::generate();

        $registro = RegistroEspecimen::crear(
            id: $registroId,
            nombreCientifico: $nombreCientifico,
            noCatalogado: $noCatalogado,
            estadoInicial: $estadoInicial,
            datosDwC: $datosDwC,
            normalizaciones: $normalizaciones,
        );

        $this->registros[(string) $registroId] = $registro;
        $this->recalcularEstadoMatriz();

        return (string) $registroId;
    }

    /**
     * Acepta una sugerencia de corrección tipográfica para un registro.
     * Solo aplica a solicitudes de tipo Depósito.
     */
    public function aceptarSugerencia(string $registroId, string $especieCorregida): void
    {
        if ($this->tipoTramite->equals(TipoTramite::Donacion)) {
            throw new \DomainException(
                'No se permite la corrección tipográfica en solicitudes de tipo Donación'
            );
        }

        $registro = $this->obtenerRegistroOFallar($registroId);
        $especieOriginal = $registro->nombreCientifico();

        $this->validarRegistrosUnicos(nombresPropuestos: [$registroId => $especieCorregida]);
        $registro->aceptarCorreccion($especieCorregida);

        $this->events[] = new SugerenciaTaxonomicaAceptada(
            matrizId: $this->id,
            registroId: $registroId,
            especieOriginal: $especieOriginal,
            especieCorregida: $especieCorregida,
        );

        $this->recalcularEstadoMatriz();
    }

    /**
     * Justifica un hallazgo taxonómico no catalogado.
     * Transiciona el registro a ValidacionManualPorCuraduria y la matriz a CargadaConAlertas.
     */
    public function justificarRegistro(string $registroId, string $motivoJustificacion, ?string $comentarioJustificacion = null): void
    {
        $registro = $this->obtenerRegistroOFallar($registroId);

        $registro->justificar($motivoJustificacion, $comentarioJustificacion);

        $this->estado = EstadoMatrizEspecies::CargadaConAlertas;

        $this->events[] = new HallazgoTaxonomicoJustificado(
            matrizId: $this->id,
            registroId: $registroId,
            especie: $registro->nombreCientifico(),
            motivoJustificacion: $motivoJustificacion,
        );
    }

    /**
     * Marca un registro como no catalogado tras la validación taxonómica.
     */
    public function marcarRegistroNoCatalogado(string $registroId): void
    {
        $registro = $this->obtenerRegistroOFallar($registroId);
        $registro->marcarComoNoCatalogado();
    }

    /**
     * Deriva a curaduría un nombre que el depositante confirma como correcto,
     * pese a que el catálogo propuso otra grafía.
     */
    public function mantenerNombreOriginal(string $registroId, string $motivoJustificacion, ?string $comentarioJustificacion = null): void
    {
        if ($this->tipoTramite->equals(TipoTramite::Donacion)) {
            throw new \DomainException(
                'No se permite modificar la identificación original en solicitudes de tipo Donación',
            );
        }

        $registro = $this->obtenerRegistroOFallar($registroId);
        $registro->mantenerNombreOriginal($motivoJustificacion, $comentarioJustificacion);

        $this->estado = EstadoMatrizEspecies::CargadaConAlertas;

        $this->events[] = new HallazgoTaxonomicoJustificado(
            matrizId: $this->id,
            registroId: $registroId,
            especie: $registro->nombreCientifico(),
            motivoJustificacion: $motivoJustificacion,
        );
    }

    /** Confirma en el agregado el resultado exacto de la validación taxonómica. */
    public function validarRegistroCatalogado(string $registroId): void
    {
        $registro = $this->obtenerRegistroOFallar($registroId);
        $registro->validarTecnicamente();
        $this->recalcularEstadoMatriz();
    }

    public function aceptarIdentificacionConSp(string $registroId): bool
    {
        if (! $this->obtenerRegistroOFallar($registroId)->aceptarIdentificacionConSp()) {
            return false;
        }

        $this->recalcularEstadoMatriz();

        return true;
    }

    /**
     * Revierte una sugerencia de corrección tipográfica previamente aceptada.
     * Solo aplica a solicitudes de tipo Depósito.
     */
    public function revertirSugerencia(string $registroId): void
    {
        if ($this->tipoTramite->equals(TipoTramite::Donacion)) {
            throw new \DomainException(
                'No se permite revertir correcciones en solicitudes de tipo Donación'
            );
        }

        $registro = $this->obtenerRegistroOFallar($registroId);
        $especieOriginal = $registro->nombreCientifico();

        $registro->revertirCorreccion();

        $this->events[] = new SugerenciaTaxonomicaRevertida(
            matrizId: $this->id,
            registroId: $registroId,
            especieOriginal: $especieOriginal,
        );

        $this->recalcularEstadoMatriz();
    }

    /**
     * Cambia el motivo de justificación de un registro ya justificado.
     */
    public function cambiarJustificacionRegistro(string $registroId, string $nuevoMotivo, ?string $comentarioJustificacion = null): void
    {
        $registro = $this->obtenerRegistroOFallar($registroId);

        $registro->cambiarJustificacion($nuevoMotivo, $comentarioJustificacion);

        $this->events[] = new JustificacionTaxonomicaCambiada(
            matrizId: $this->id,
            registroId: $registroId,
            especie: $registro->nombreCientifico(),
            nuevoMotivo: $nuevoMotivo,
        );
    }

    // ── Queries ──────────────────────────────────────────────────

    public function id(): MatrizEspeciesId
    {
        return $this->id;
    }

    public function solicitudId(): string
    {
        return $this->solicitudId;
    }

    public function tipoTramite(): string
    {
        return $this->tipoTramite->value;
    }

    public function estado(): EstadoMatrizEspecies
    {
        return $this->estado;
    }

    public function estadoRegistro(string $registroId): EstadoRegistroEspecimen
    {
        return $this->obtenerRegistroOFallar($registroId)->estado();
    }

    public function nombreCientificoDeRegistro(string $registroId): string
    {
        return $this->obtenerRegistroOFallar($registroId)->nombreCientifico();
    }

    public function contieneEspecimen(string $nombreCientifico): bool
    {
        foreach ($this->registros as $registro) {
            if ($registro->nombreCientifico() === $nombreCientifico) {
                return true;
            }
        }

        return false;
    }

    public function especimenEsNoCatalogado(string $registroId): bool
    {
        return $this->obtenerRegistroOFallar($registroId)->esNoCatalogado();
    }

    /**
     * Retorna los IDs de registros no catalogados que aún no han sido justificados.
     *
     * @return string[]
     */
    public function registrosPendientesDeJustificacion(): array
    {
        $pendientes = [];

        foreach ($this->registros as $id => $registro) {
            if ($registro->esNoCatalogado() && $registro->motivoJustificacion() === null) {
                $pendientes[] = $id;
            }
        }

        return $pendientes;
    }

    public function todosLosHallazgosJustificados(): bool
    {
        return empty($this->registrosPendientesDeJustificacion());
    }

    /**
     * Invariante de envío: debe existir al menos un espécimen y todos los
     * registros deben estar resueltos técnica o curatorialmente.
     */
    public function estaCompletaParaEnvio(): bool
    {
        if ($this->registros === []) {
            return false;
        }

        foreach ($this->registros as $registro) {
            if (array_filter($registro->normalizaciones(), static fn (array $cambio): bool => ! empty($cambio['invalido'])) !== []) {
                return false;
            }
            $resuelto = $registro->estado()->equals(EstadoRegistroEspecimen::ValidadoTecnicamente)
                || $registro->estado()->equals(EstadoRegistroEspecimen::ValidacionManualPorCuraduria);

            if (! $resuelto) {
                return false;
            }

            if ($registro->estado()->equals(EstadoRegistroEspecimen::ValidacionManualPorCuraduria)
                && $registro->motivoJustificacion() === null
            ) {
                return false;
            }
        }

        return true;
    }

    public function identificacionOriginalConservada(): bool
    {
        return $this->identificacionOriginalConservada;
    }

    /**
     * @return array<string, RegistroEspecimen>
     */
    public function registros(): array
    {
        return $this->registros;
    }

    /**
     * Todas las correcciones que curaduría aplicó sobre celdas anómalas de la matriz,
     * con la especie a la que pertenece cada una.
     *
     * Se agrega aquí para poder avisar al depositante una sola vez —al aprobar la
     * solicitud— en lugar de un correo por celda tocada.
     *
     * @return list<array{campo: string, anterior: mixed, nuevo: mixed, curadorId: string, corregidoEn: string, especie: string}>
     */
    public function correccionesCuratoriales(): array
    {
        $correcciones = [];

        foreach ($this->registros as $registro) {
            foreach ($registro->correccionesCuratoriales() as $correccion) {
                $correcciones[] = $correccion + ['especie' => $registro->nombreCientifico()];
            }
        }

        return $correcciones;
    }

    /**
     * @return array<string, mixed>
     */
    public function camposDwCPresentes(): array
    {
        return $this->camposDwCPresentes;
    }

    /**
     * Campos DwC recomendados que no estaban presentes en el Excel.
     * Poblado tras llamar a validarCamposDwC(). No bloquea la carga.
     *
     * @return string[]
     */
    public function camposRecomendadosFaltantes(): array
    {
        return $this->camposRecomendadosFaltantes;
    }

    /**
     * Extrae y vacía la cola interna de eventos. El Handler los publica tras guardar.
     *
     * @return DomainEvent[]
     */
    public function pullEvents(): array
    {
        $events = $this->events;
        $this->events = [];

        return $events;
    }

    // ── Reconstitución desde persistencia ────────────────────────

    /**
     * @param  array<string, mixed>  $camposDwCPresentes
     * @param  array<string, RegistroEspecimen>  $registros
     */
    public static function reconstituir(
        MatrizEspeciesId $id,
        string $solicitudId,
        TipoTramite $tipoTramite,
        EstadoMatrizEspecies $estado,
        array $camposDwCPresentes,
        array $registros,
        bool $identificacionOriginalConservada,
    ): self {
        $matriz = new self;
        $matriz->id = $id;
        $matriz->solicitudId = $solicitudId;
        $matriz->tipoTramite = $tipoTramite;
        $matriz->estado = $estado;
        $matriz->camposDwCPresentes = $camposDwCPresentes;
        $matriz->registros = $registros;
        $matriz->identificacionOriginalConservada = $identificacionOriginalConservada;

        if ($tipoTramite === TipoTramite::Deposito) {
            $retiroAdvertencia = false;
            foreach ($registros as $registro) {
                if ($registro->estado() === EstadoRegistroEspecimen::ValidacionManualPorCuraduria && $registro->aceptarIdentificacionConSp()) {
                    $retiroAdvertencia = true;
                }
            }

            if ($retiroAdvertencia && $estado === EstadoMatrizEspecies::CargadaConAlertas
                && array_filter($registros, static fn (RegistroEspecimen $registro): bool =>
                    $registro->estado() !== EstadoRegistroEspecimen::ValidadoTecnicamente || $registro->camposAnomalos() !== []) === []) {
                $matriz->estado = EstadoMatrizEspecies::ValidadaTecnicamente;
            }
        }

        return $matriz;
    }

    // ── Helpers privados ─────────────────────────────────────────

    private function obtenerRegistroOFallar(string $registroId): RegistroEspecimen
    {
        if (! isset($this->registros[$registroId])) {
            throw RegistroEspecimenNoEncontradoException::conId($registroId);
        }

        return $this->registros[$registroId];
    }

    /**
     * Recalcula el estado de la matriz basándose en el estado de todos sus registros.
     * Si todos los registros están validados, la matriz transiciona a ValidadaTecnicamente.
     */
    private function recalcularEstadoMatriz(): void
    {
        $todosValidados = true;

        foreach ($this->registros as $registro) {
            if (array_filter($registro->normalizaciones(), static fn (array $cambio): bool => ! empty($cambio['invalido'])) !== []
                || (! $registro->estado()->equals(EstadoRegistroEspecimen::ValidadoTecnicamente)
                && ! $registro->estado()->equals(EstadoRegistroEspecimen::ValidacionManualPorCuraduria))) {
                $todosValidados = false;
                break;
            }
        }

        if ($todosValidados && ! $this->estado->equals(EstadoMatrizEspecies::ValidadaTecnicamente)) {
            $this->estado = EstadoMatrizEspecies::ValidadaTecnicamente;

            $this->events[] = new MatrizValidadaTecnicamente(
                matrizId: $this->id,
                solicitudId: $this->solicitudId,
            );
        } elseif (! $todosValidados && $this->estado->equals(EstadoMatrizEspecies::ValidadaTecnicamente)) {
            $this->estado = EstadoMatrizEspecies::Pendiente;
        }
    }
}
