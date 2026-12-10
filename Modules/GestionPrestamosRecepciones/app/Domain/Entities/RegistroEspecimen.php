<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Domain\Entities;

use Modules\GestionPrestamosRecepciones\Domain\Services\EsquemaMatriz;
use Modules\GestionPrestamosRecepciones\Domain\Services\NormalizadorCamposDwC;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\EstadoRegistroEspecimen;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\RegistroEspecimenId;

/**
 * Entidad que representa un registro individual de espécimen dentro de una
 * {@see MatrizEspecies}.
 *
 * Conserva el nombre científico declarado, una posible corrección taxonómica, su
 * registro Darwin Core completo (normalizado) y su estado de validación
 * ({@see EstadoRegistroEspecimen}). Soporta aceptar/revertir correcciones
 * tipográficas y justificar hallazgos no catalogados. Los cambios de estado se
 * validan en cada método de negocio.
 */
final class RegistroEspecimen
{
    public const MOTIVO_REVISION_IDENTIFICACION_PARCIAL = 'Identificación parcial declarada en el Excel. Requiere revisión taxonómica de curaduría.';

    private RegistroEspecimenId $id;

    private string $nombreCientifico;

    private ?string $nombreCorregido;

    private EstadoRegistroEspecimen $estado;

    private bool $noCatalogado;

    private ?string $motivoJustificacion;

    private ?string $comentarioJustificacion;

    /** @var array<string, mixed> Registro DwC completo normalizado desde el Excel */
    private array $datosDwC = [];

    /** @var list<array{campo: string, original: mixed, normalizado: mixed}> Campos que fueron normalizados */
    private array $normalizaciones = [];

    /**
     * Correcciones que el curador aplicó sobre celdas anómalas, en orden cronológico.
     *
     * Es la auditoría de la edición curatorial: el depositante firma una declaración al
     * enviar la matriz, así que si alguien la retoca después tiene que quedar constancia
     * de quién, qué campo, con qué valores y cuándo. Nunca se sobrescribe una entrada.
     *
     * @var list<array{campo: string, anterior: mixed, nuevo: mixed, curadorId: string, corregidoEn: string}>
     */
    private array $correccionesCuratoriales = [];

    private function __construct() {}

    /**
     * @param  array<string, mixed>  $datosDwC  Registro DwC completo normalizado
     * @param  list<array{campo: string, original: mixed, normalizado: mixed}>  $normalizaciones
     */
    public static function crear(
        RegistroEspecimenId $id,
        string $nombreCientifico,
        bool $noCatalogado = false,
        EstadoRegistroEspecimen $estadoInicial = EstadoRegistroEspecimen::Pendiente,
        array $datosDwC = [],
        array $normalizaciones = [],
    ): self {
        if (trim($nombreCientifico) === '') {
            throw new \DomainException('El nombre científico del espécimen no puede estar vacío');
        }

        $registro = new self;
        $registro->id = $id;
        $registro->nombreCientifico = $nombreCientifico;
        $registro->nombreCorregido = null;
        $registro->estado = $estadoInicial;
        $registro->noCatalogado = $noCatalogado;
        $registro->motivoJustificacion = null;
        $registro->comentarioJustificacion = null;
        $registro->datosDwC = $datosDwC;
        $registro->normalizaciones = $normalizaciones;

        return $registro;
    }

    /**
     * Acepta una corrección tipográfica del nombre científico, marcándolo como
     * catalogado y validado. Solo permitido en estado Pendiente.
     *
     * @throws \DomainException Si la especie corregida está vacía o el estado no es Pendiente.
     */
    public function aceptarCorreccion(string $especieCorregida): void
    {
        if (trim($especieCorregida) === '') {
            throw new \DomainException('La especie corregida no puede estar vacía');
        }

        if (! $this->estado->equals(EstadoRegistroEspecimen::Pendiente)) {
            throw new \DomainException(
                sprintf(
                    'Solo se puede aceptar una corrección en estado "Pendiente", estado actual: "%s"',
                    $this->estado->value
                )
            );
        }

        $this->nombreCorregido = $especieCorregida;
        $this->noCatalogado = false;
        $this->estado = EstadoRegistroEspecimen::ValidadoTecnicamente;
    }

    /**
     * Justifica un hallazgo no catalogado, transicionándolo a validación manual por
     * curaduría. Solo permitido en registros marcados como no catalogados.
     *
     * @param  string|null  $comentario  Comentario libre opcional del depositante para el curador.
     *
     * @throws \DomainException Si el motivo está vacío o el registro no es no catalogado.
     */
    public function justificar(string $motivo, ?string $comentario = null): void
    {
        if (trim($motivo) === '') {
            throw new \DomainException('El motivo de justificación no puede estar vacío');
        }

        if (! $this->noCatalogado) {
            throw new \DomainException(
                'Solo se pueden justificar registros marcados como no catalogados'
            );
        }

        $this->motivoJustificacion = $motivo;
        $this->comentarioJustificacion = $this->normalizarComentario($comentario);
        $this->estado = EstadoRegistroEspecimen::ValidacionManualPorCuraduria;
    }

    public function marcarComoNoCatalogado(): void
    {
        $this->noCatalogado = true;
    }

    /**
     * Conserva el nombre declarado cuando una sugerencia automática no representa
     * correctamente la identificación del depositante. La decisión queda a
     * revisión manual de curaduría y nunca convierte la sugerencia en dato final.
     *
     * @throws \DomainException Si el registro ya fue resuelto o no existe motivo.
     */
    public function mantenerNombreOriginal(string $motivo, ?string $comentario = null): void
    {
        if (trim($motivo) === '') {
            throw new \DomainException('El motivo de justificación no puede estar vacío');
        }

        if (! $this->estado->equals(EstadoRegistroEspecimen::Pendiente)) {
            throw new \DomainException(
                sprintf(
                    'Solo se puede conservar el nombre original en estado "Pendiente", estado actual: "%s"',
                    $this->estado->value,
                ),
            );
        }

        $this->nombreCorregido = null;
        $this->noCatalogado = true;
        $this->motivoJustificacion = $motivo;
        $this->comentarioJustificacion = $this->normalizarComentario($comentario);
        $this->estado = EstadoRegistroEspecimen::ValidacionManualPorCuraduria;
    }

    /**
     * Confirma que el nombre declarado fue encontrado sin ambigüedad en el
     * catálogo taxonómico. Nunca oculta un hallazgo no catalogado.
     */
    public function validarTecnicamente(): void
    {
        if (! $this->estado->equals(EstadoRegistroEspecimen::Pendiente)) {
            return;
        }

        if ($this->noCatalogado) {
            throw new \DomainException(
                'Un registro no catalogado requiere justificación antes de considerarse completo'
            );
        }

        $this->estado = EstadoRegistroEspecimen::ValidadoTecnicamente;
    }

    public function aceptarIdentificacionConSp(): bool
    {
        if (! EsquemaMatriz::identificacionConSp($this->nombreCientifico)) {
            return false;
        }

        $advertenciaAutomatica = $this->estado === EstadoRegistroEspecimen::ValidacionManualPorCuraduria
            && $this->motivoJustificacion === self::MOTIVO_REVISION_IDENTIFICACION_PARCIAL
            && $this->comentarioJustificacion === null
            && $this->nombreCorregido === null;
        if ($this->estado !== EstadoRegistroEspecimen::Pendiente && ! $advertenciaAutomatica) {
            return false;
        }

        $this->noCatalogado = false;
        $this->motivoJustificacion = null;
        $this->estado = EstadoRegistroEspecimen::ValidadoTecnicamente;

        return true;
    }

    /**
     * Revierte una corrección previamente aceptada, devolviendo el registro a Pendiente.
     *
     * @throws \DomainException Si el registro no había sido corregido por sugerencia.
     */
    public function revertirCorreccion(): void
    {
        if (! $this->estado->equals(EstadoRegistroEspecimen::ValidadoTecnicamente) || $this->nombreCorregido === null) {
            throw new \DomainException(
                'Solo se puede revertir una corrección en registros que fueron corregidos por sugerencia'
            );
        }

        $this->nombreCorregido = null;
        $this->estado = EstadoRegistroEspecimen::Pendiente;
    }

    /**
     * Cambia el motivo de justificación de un registro ya justificado.
     *
     * @param  string|null  $comentario  Comentario libre opcional del depositante para el curador.
     *
     * @throws \DomainException Si el motivo está vacío o el estado no es ValidacionManualPorCuraduria.
     */
    public function cambiarJustificacion(string $nuevoMotivo, ?string $comentario = null): void
    {
        if (trim($nuevoMotivo) === '') {
            throw new \DomainException('El motivo de justificación no puede estar vacío');
        }

        if (! $this->estado->equals(EstadoRegistroEspecimen::ValidacionManualPorCuraduria)) {
            throw new \DomainException(
                'Solo se puede cambiar la justificación de registros en estado "Validación Manual por Curaduría"'
            );
        }

        $this->motivoJustificacion = $nuevoMotivo;
        $this->comentarioJustificacion = $this->normalizarComentario($comentario);
    }

    /**
     * Normaliza el comentario libre: recorta espacios y convierte cadena vacía en null.
     */
    private function normalizarComentario(?string $comentario): ?string
    {
        if ($comentario === null) {
            return null;
        }

        $comentario = trim($comentario);

        return $comentario === '' ? null : $comentario;
    }

    // ── Queries ──────────────────────────────────────────────────

    public function id(): RegistroEspecimenId
    {
        return $this->id;
    }

    public function nombreCientifico(): string
    {
        return $this->nombreCientifico;
    }

    public function nombreCorregido(): ?string
    {
        return $this->nombreCorregido;
    }

    public function estado(): EstadoRegistroEspecimen
    {
        return $this->estado;
    }

    public function esNoCatalogado(): bool
    {
        return $this->noCatalogado;
    }

    public function motivoJustificacion(): ?string
    {
        return $this->motivoJustificacion;
    }

    public function comentarioJustificacion(): ?string
    {
        return $this->comentarioJustificacion;
    }

    /** @return array<string, mixed> */
    public function datosDwC(): array
    {
        return $this->datosDwC;
    }

    public function incorporarPermisos(string $recoleccion, string $movilizacion): bool
    {
        $nuevo = array_replace($this->datosDwC, ['researchPermit' => $recoleccion, 'transportPermit' => $movilizacion]);
        if ($nuevo === $this->datosDwC) {
            return false;
        }
        $this->datosDwC = $nuevo;

        return true;
    }

    /** @return list<array{campo: string, original: mixed, normalizado: mixed}> */
    public function normalizaciones(): array
    {
        return $this->normalizaciones;
    }

    public function revalidarPrecisionCoordenadas(NormalizadorCamposDwC $normalizador): bool
    {
        $actualizado = false;
        $cambios = [];
        foreach ($this->normalizaciones as $cambio) {
            $campo = $cambio['campo'];
            if (($cambio['mensaje'] ?? '') !== 'Debe tener entre 1 y 4 decimales'
                || ! in_array($campo, ['decimalLatitude', 'decimalLongitude'], true)) {
                $cambios[] = $cambio;
                continue;
            }
            $resultado = $normalizador->normalizar([$campo => $this->datosDwC[$campo] ?? $cambio['original']]);
            $this->datosDwC[$campo] = $resultado->registro[$campo];
            array_push($cambios, ...$resultado->cambios);
            $actualizado = true;
        }
        $this->normalizaciones = $cambios;

        return $actualizado;
    }

    // ── Reconstitución desde persistencia ────────────────────────

    /**
     * @param  array<string, mixed>  $datosDwC
     * @param  list<array{campo: string, original: mixed, normalizado: mixed}>  $normalizaciones
     */
    public static function reconstituir(
        RegistroEspecimenId $id,
        string $nombreCientifico,
        ?string $nombreCorregido,
        EstadoRegistroEspecimen $estado,
        bool $noCatalogado,
        ?string $motivoJustificacion,
        array $datosDwC = [],
        array $normalizaciones = [],
        ?string $comentarioJustificacion = null,
        array $correccionesCuratoriales = [],
    ): self {
        $registro = new self;
        $registro->id = $id;
        $registro->nombreCientifico = $nombreCientifico;
        $registro->nombreCorregido = $nombreCorregido;
        $registro->estado = $estado;
        $registro->noCatalogado = $noCatalogado;
        $registro->motivoJustificacion = $motivoJustificacion;
        $registro->comentarioJustificacion = $comentarioJustificacion;
        $registro->datosDwC = $datosDwC;
        $registro->normalizaciones = $normalizaciones;
        $registro->correccionesCuratoriales = $correccionesCuratoriales;

        return $registro;
    }

    // ── Edición curatorial ────────────────────────────────────────────────────────

    /**
     * Corrige una celda que la normalización marcó como inválida.
     *
     * Existe para no devolver un trámite entero al depositante por un dígito de más en
     * una coordenada. El alcance es deliberadamente estrecho:
     *
     *  - Solo se tocan campos que ya están marcados como inválidos. Lo que el sistema
     *    dio por bueno no se reescribe.
     *  - Nunca la identificación taxonómica: el nombre científico es la declaración
     *    del depositante y corregirlo es otra conversación ({@see aceptarCorreccion()}).
     *  - Cada cambio deja rastro en {@see correccionesCuratoriales()}.
     *
     * @param  mixed  $valorNormalizado  Valor ya validado por el normalizador de dominio.
     *
     * @throws \DomainException Si el campo no estaba marcado como inválido.
     */
    public function corregirCeldaAnomala(
        string $campo,
        mixed $valorNormalizado,
        string $curadorId,
        \DateTimeImmutable $corregidoEn,
    ): void {
        if (trim($curadorId) === '') {
            throw new \DomainException('Toda corrección curatorial debe registrar quién la hizo');
        }

        $indice = $this->indiceNormalizacionInvalida($campo);

        if ($indice === null) {
            throw new \DomainException(
                "El campo \"{$campo}\" no está marcado como anómalo: la edición curatorial solo sana celdas señaladas por el sistema"
            );
        }

        $anterior = $this->datosDwC[$campo] ?? null;

        $this->datosDwC[$campo] = $valorNormalizado;

        // La celda deja de estar en falta, pero se conserva el valor original que
        // declaró el depositante para no perder de vista qué se cambió.
        $this->normalizaciones[$indice] = [
            'campo' => $campo,
            'original' => $this->normalizaciones[$indice]['original'] ?? $anterior,
            'normalizado' => $valorNormalizado,
            'corregidoPorCuraduria' => true,
        ];

        $this->correccionesCuratoriales[] = [
            'campo' => $campo,
            'anterior' => $anterior,
            'nuevo' => $valorNormalizado,
            'curadorId' => $curadorId,
            'corregidoEn' => $corregidoEn->format(DATE_ATOM),
        ];
    }

    /** Campos que el curador puede sanar: los que la normalización marcó como inválidos. */
    public function camposAnomalos(): array
    {
        $campos = [];
        foreach ($this->normalizaciones as $n) {
            if (! empty($n['invalido'])) {
                $campos[] = $n['campo'];
            }
        }

        return array_values(array_unique($campos));
    }

    /** @return list<array{campo: string, anterior: mixed, nuevo: mixed, curadorId: string, corregidoEn: string}> */
    public function correccionesCuratoriales(): array
    {
        return $this->correccionesCuratoriales;
    }

    public function fueCorregidoPorCuraduria(): bool
    {
        return $this->correccionesCuratoriales !== [];
    }

    private function indiceNormalizacionInvalida(string $campo): ?int
    {
        foreach ($this->normalizaciones as $i => $n) {
            if (($n['campo'] ?? null) === $campo && ! empty($n['invalido'])) {
                return $i;
            }
        }

        return null;
    }
}
