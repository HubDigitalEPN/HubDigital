<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Presentation\Http\Controllers\Investigador;

use App\Concerns\HandlesDomainExceptions;
use App\Services\ConsultaRucSri;
use App\Support\CatalogoLocalidadesDeposito;
use App\Support\CatalogoLocalidadesEcuador;
use App\Support\CatalogoTerritorialEcuador;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Modules\GestionPrestamosRecepciones\Application\Ports\CatalogoCuraduriaPort;
use Modules\GestionPrestamosRecepciones\Application\Ports\ValidacionFirmaElectronicaPort;
use Modules\GestionPrestamosRecepciones\Application\Ports\ValidacionTaxonomicaPort;
use Modules\GestionPrestamosRecepciones\Application\UseCases\AceptarSugerenciaTaxonomica\AceptarSugerenciaTaxonomicaHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\AceptarSugerenciaTaxonomica\AceptarSugerenciaTaxonomicaInput;
use Modules\GestionPrestamosRecepciones\Application\UseCases\ActualizarOrigenSolicitudDeposito\ActualizarOrigenSolicitudDepositoHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\ActualizarOrigenSolicitudDeposito\ActualizarOrigenSolicitudDepositoInput;
use Modules\GestionPrestamosRecepciones\Application\UseCases\CambiarJustificacionTaxonomica\CambiarJustificacionTaxonomicaHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\CambiarJustificacionTaxonomica\CambiarJustificacionTaxonomicaInput;
use Modules\GestionPrestamosRecepciones\Application\UseCases\CargarMatrizEspecies\CargarMatrizEspeciesHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\CargarMatrizEspecies\CargarMatrizEspeciesInput;
use Modules\GestionPrestamosRecepciones\Application\UseCases\CompletarDatosManualmente\CompletarDatosManualesHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\CompletarDatosManualmente\CompletarDatosManualesInput;
use Modules\GestionPrestamosRecepciones\Application\UseCases\DeterminarDocumentacionRequerida\DeterminarDocumentacionRequeridaHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\DeterminarDocumentacionRequerida\DeterminarDocumentacionRequeridaInput;
use Modules\GestionPrestamosRecepciones\Application\UseCases\EnviarSolicitudDeposito\EnviarSolicitudDepositoHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\EnviarSolicitudDeposito\EnviarSolicitudDepositoInput;
use Modules\GestionPrestamosRecepciones\Application\UseCases\JustificarHallazgoTaxonomico\JustificarHallazgoTaxonomicoHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\JustificarHallazgoTaxonomico\JustificarHallazgoTaxonomicoInput;
use Modules\GestionPrestamosRecepciones\Application\UseCases\MantenerNombreTaxonomicoOriginal\MantenerNombreTaxonomicoOriginalHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\MantenerNombreTaxonomicoOriginal\MantenerNombreTaxonomicoOriginalInput;
use Modules\GestionPrestamosRecepciones\Application\UseCases\RegistrarSolicitudDeposito\RegistrarSolicitudDepositoHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\RegistrarSolicitudDeposito\RegistrarSolicitudDepositoInput;
use Modules\GestionPrestamosRecepciones\Application\UseCases\RevertirSugerenciaTaxonomica\RevertirSugerenciaTaxonomicaHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\RevertirSugerenciaTaxonomica\RevertirSugerenciaTaxonomicaInput;
use Modules\GestionPrestamosRecepciones\Application\UseCases\SolicitarRevisionDocumental\SolicitarRevisionDocumentalHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\SolicitarRevisionDocumental\SolicitarRevisionDocumentalInput;
use Modules\GestionPrestamosRecepciones\Application\UseCases\ValidarDocumentacionInicial\ValidarDocumentacionInicialHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\ValidarDocumentacionInicial\ValidarDocumentacionInicialInput;
use Modules\GestionPrestamosRecepciones\Domain\Entities\MatrizEspecies;
use Modules\GestionPrestamosRecepciones\Domain\Entities\RegistroEspecimen;
use Modules\GestionPrestamosRecepciones\Domain\Exceptions\CamposDwCFaltantesException;
use Modules\GestionPrestamosRecepciones\Domain\Exceptions\CamposObligatoriosVaciosException;
use Modules\GestionPrestamosRecepciones\Domain\Exceptions\SolicitudDepositoYaProcesada;
use Modules\GestionPrestamosRecepciones\Domain\Repositories\MatrizEspeciesRepositoryInterface;
use Modules\GestionPrestamosRecepciones\Domain\Services\EsquemaMatriz;
use Modules\GestionPrestamosRecepciones\Domain\Services\NormalizadorCamposDwC;
use Modules\GestionPrestamosRecepciones\Domain\Services\ReglaCantidadesMaterial;
use Modules\GestionPrestamosRecepciones\Domain\Services\ReglaDocumentacionRequerida;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\EstadoRegistroEspecimen;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\EstadoSolicitudDeposito;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\MatrizEspeciesId;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\TipoTramite;
use Modules\GestionPrestamosRecepciones\Infrastructure\Files\LectorMatrizDeposito;
use Modules\GestionPrestamosRecepciones\Infrastructure\Files\PlantillaMatrizDepositante;
use Modules\GestionPrestamosRecepciones\Infrastructure\Jobs\ClasificarDocumentoCargadoJob;
use Modules\GestionPrestamosRecepciones\Infrastructure\Jobs\ExtraccionDatosDocumentoJob;
use Modules\GestionPrestamosRecepciones\Infrastructure\Jobs\VerificarFirmaDocumentoJob;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\MatrizEspeciesEloquentModel;
use Modules\GestionPrestamosRecepciones\Infrastructure\Documentos\RepresentanteSolicitud;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\SolicitudDepositoEloquentModel;
use Modules\GestionPrestamosRecepciones\Infrastructure\Services\AsistenteDocumentalDepositos;
use Modules\GestionPrestamosRecepciones\Infrastructure\Services\EliminarBorradorConArchivos;
use Modules\GestionPrestamosRecepciones\Infrastructure\Services\InvalidarFirmaSolicitud;
use Modules\GestionPrestamosRecepciones\Infrastructure\Storage\AlmacenamientoDepositos;
use Modules\GestionPrestamosRecepciones\Infrastructure\Storage\ColaFirmasSolicitudR2;
use Modules\GestionPrestamosRecepciones\Infrastructure\Storage\DocumentoDepositoRechazado;
use Modules\GestionPrestamosRecepciones\Infrastructure\Storage\ValidacionPreviaDocumentoDeposito;
use Modules\GestionPrestamosRecepciones\Presentation\Support\FechaEcuador;
use Modules\GestionPrestamosRecepciones\Presentation\Support\GeneradorPdfSolicitudDeposito;
use Modules\GestionPrestamosRecepciones\Presentation\Support\PasosWizardDeposito;
use Modules\GestionPrestamosRecepciones\Presentation\Support\ReglasSolicitudDeposito;
use Modules\GestionPrestamosRecepciones\Presentation\Support\TextoSolicitudDeposito;
use Modules\InventarioGestionColeccion\Infrastructure\SeguimientoFisico\Persistence\Eloquent\Models\TaxonEloquentModel;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Componente Livewire para el registro de una solicitud de depósito o donación.
 */
#[Layout('layouts.app', params: ['title' => 'Nueva Solicitud de Depósito'])]
final class RegistroSolicitudDeposito extends Component
{
    use HandlesDomainExceptions;
    use WithFileUploads;

    // ── Wizard ────────────────────────────────────────────────────────────────────

    // Conservar los identificadores persistidos evita reinterpretar borradores
    // antiguos de Detalle (7) y Envío (8). El stepper muestra siete pasos consecutivos.
    private const PASOS_VISIBLES = PasosWizardDeposito::DESTINOS;

    public int $paso = 0;

    /** @var int[] */
    #[Locked]
    public array $pasosCompletados = [];

    public bool $borradorRestaurado = false;

    /** El wizard se abrió para corregir una solicitud rechazada (subsanable). */
    public bool $modoCorreccion = false;

    /** Comentario del curador a corregir (visible mientras se edita). */
    public string $comentarioCurador = '';

    // ── Paso 1 – Trámite ──────────────────────────────────────────────────────────

    public string $tipoTramite = '';

    #[Locked]
    public ?string $solicitudId = null;

    public string $numeroSolicitud = '';

    public string $solicitudNombrePermiso = '';

    public string $solicitudCedula = '';

    public string $solicitudTipoIdentificacion = 'cedula';

    #[Locked]
    public string $solicitudTexto = '';

    #[Locked]
    public bool $solicitudCambiosPendientes = false;

    #[Locked]
    public array $solicitudCamposPendientes = [];

    #[Locked]
    public bool $solicitudOficioAnteriorFirmado = false;

    #[Locked]
    public int $solicitudDocumentoVersion = 1;

    #[Locked]
    public bool $firmaInvalidadaPorEdicion = false;

    #[Locked]
    public array $solicitudIdentificacionConsulta = [];

    #[Locked]
    public string $solicitudIdentificacionConsultada = '';

    public string $solicitudCargo = '';

    public string $solicitudGrupo = '';

    public string $solicitudProyecto = '';

    public string $solicitudInstitucion = '';

    public string $solicitudCorreo = '';

    public string $solicitudOficio = '';

    public bool $mostrarVistaPdfSolicitud = false;

    // ── Paso 2 – Origen ───────────────────────────────────────────────────────────

    public string $origenRecoleccion = 'Nacional (Ecuador)';

    public string $situacionRegulatoria = '';

    public string $provincia = '';

    public string $localidadOrigenCodigo = '';

    public string $finalidadActividad = '';

    public string $busquedaLocalidadOrigen = '';

    public array $rechazosDocumentos = [];

    public string $localidad = '';

    // ── Paso 3 – Documentos (file uploads) ───────────────────────────────────────

    public $archivoFormatoDeposito = null;

    public $archivoFormatoDonacion = null;

    public $archivoAutorizacionMae = null;

    public $archivoPermisoMovilizacion = null;

    public $archivoCartaJustificacion = null;

    public $archivoCartaProcedencia = null;

    public $archivoCartaCesion = null;

    /** @var string[] */
    public array $documentosRequeridos = [];

    /** @var array<string, string> [nombre => ruta_storage] */
    #[Locked]
    public array $documentosCargados = [];

    /** @var array<string, string> [nombre => nombre_original_archivo] */
    #[Locked]
    public array $nombresArchivosOriginales = [];

    public bool $intervencionCuratoriaActiva = false;

    public string $preguntaAsistencia = '';

    /** @var list<array{rol:string,texto:string}> */
    public array $mensajesAsistencia = [];

    public bool $extraccionProcesando = false;

    public bool $analisisDocumentalCompletado = false;

    /** Timestamp Unix del momento en que se despachó el job de extracción. */
    public int $extraccionIniciadaEn = 0;

    /**
     * Tipo de advertencia cuando la extracción no puede completarse.
     * Valores posibles: '' | 'error_modelo' | 'error_cola' | 'error_procesamiento'
     */
    public string $advertenciaExtraccion = '';

    /** @var string[] */
    #[Locked]
    public array $documentosProcesados = [];

    public string $estadoValidacionContenido = '';

    /** @var list<string> */
    public array $erroresDocumentales = [];

    /** @var list<string> */
    public array $advertenciasDocumentales = [];

    #[Locked]
    public ?array $confirmacionContenidoPendiente = null;

    #[Locked]
    public array $documentosContenidoIncierto = [];

    // ── Paso 4 – Datos ────────────────────────────────────────────────────────────

    /** @var array<string, string|null> */
    public array $datosExtraidos = [];

    /** @var array<string, mixed> Trazabilidad y confianza del OCR/autocompletado. */
    #[Locked]
    public array $metadatosExtraccion = [];

    /** @var string[] */
    public array $datosFaltantes = [];

    /** @var string[] */
    public array $datosIngresadosManualmente = [];

    /** @var array<string, string> */
    public array $datosEnEdicion = [];

    public string $cargoConsultor = '';

    public string $institucionConsultor = '';

    public string $campoEditorManual = '';

    public string $valorEditorManual = '';

    public string $localidadEspecifica = '';

    public string $estadoDocumental = '';

    /** @var array<string, string> [nombre_documento => estado_firma] */
    #[Locked]
    public array $firmasElectronicas = [];

    /** @var array<string, string> [nombre_documento => estado_validacion] */
    #[Locked]
    public array $validacionArchivos = [];

    // ── Paso 5 – Matriz de especies ─────────────────────────────────────────────

    public $archivoMatriz = null;

    #[Locked]
    public int $intervaloExtraccion = 5;

    #[Locked]
    public ?string $matrizId = null;

    public string $estadoMatriz = '';

    public bool $validacionTipograficaAplicada = false;

    public int $totalRegistros = 0;

    /** @var string[] */
    public array $camposDwCPresentes = [];

    /** @var string[] */
    public array $camposDwCCriticos = [];

    /** @var string[] */
    public array $camposDwCRecomendados = [];

    /** @var string[] Recomendados ausentes en el Excel — advertencia, no bloqueo */
    public array $camposDwCRecomendadosFaltantes = [];

    /** @var array<int, array<string, mixed>> */
    public array $registrosMatriz = [];

    /**
     * Estado de cada registro para la tabla visual.
     *
     * @var array<string, array{catalogoId: string|null, especieIngresada: string, estado: string, especieSugerida: string|null, especiesSugeridas: list<string>, especieCorregida: string|null, noCatalogado: bool, motivoJustificacion: string|null, comentarioJustificacion: string|null}>
     */
    public array $estadosRegistros = [];

    /**
     * Motivo de justificación por registro (bind del select de la matriz).
     *
     * @var array<string, string>
     */
    public array $motivosJustificacion = [];

    /**
     * Comentario libre de justificación por registro (bind del textarea de la matriz).
     *
     * @var array<string, string>
     */
    public array $comentariosJustificacion = [];

    /**
     * Motivo asignado cuando el depositante justifica solo con un comentario, sin
     * elegir un motivo explícito: describe el hecho neutro (el nombre no está en GBIF)
     * sin afirmar novedad taxonómica.
     */
    private const MOTIVO_JUSTIFICACION_NEUTRO = 'Nombre no presente en el catálogo GBIF';

    public string $archivoMatrizNombre = '';

    public bool $matrizCargada = false;

    #[Locked]
    public string $fuenteMatriz = 'manual';

    /** Matriz nativa: elimina la dependencia obligatoria de una hoja de cálculo. */
    public string $busquedaTaxon = '';

    /** @var list<array<string, mixed>> */
    public array $opcionesTaxones = [];

    /** @var array<string, mixed> */
    public array $taxonSeleccionado = [];

    /** @var list<array{codigo: string, nombre: string, rango: string}> */
    public array $catalogoGrupos = [];

    /** @var list<array{codigo: string, nombre: string, continente: string}> */
    public array $catalogoPaises = [];

    /** @var list<array<string, mixed>> */
    public array $muestrasDetectadas = [];

    /** @var array<string, string|int> */
    public array $registroNativo = [
        'scientificName' => '',
        'recordNumber' => '',
        'origin' => 'research',
        'identifiedBy' => '',
        'dateIdentified' => '',
        'researchPermit' => '',
        'transportPermit' => '',
        'decimalLatitude' => '',
        'decimalLongitude' => '',
        'verbatimLocality' => '',
        'country' => 'Ecuador',
        'countryCode' => 'EC',
        'continent' => 'South America',
        'stateProvince' => '',
        'municipality' => '',
        'eventDate' => '',
        'recordedBy' => '',
        'individualCount' => 1,
        'basisOfRecord' => 'PreservedSpecimen',
        'samplingProtocol' => '',
        'preparations' => 'ethanol',
        'occurrenceRemarks' => '',
        'datasetName' => 'Colección de Invertebrados MEPN',
    ];

    /** @var list<array<string, mixed>> */
    public array $registrosNativos = [];

    public string $errorMatriz = '';

    /** @var list<array{fila: string, campo: string}> Campos obligatorios vacíos que bloquean la carga. */
    public array $camposObligatoriosVacios = [];

    public string $filtroTabla = 'todos';

    // ── Paso 6 – Envío ────────────────────────────────────────────────────────────

    public string $estadoFinal = '';

    #[Locked]
    public string $fechaRegistroExpediente = '';

    #[Locked]
    public string $fechaActualizacionExpediente = '';

    public string $mensajeEstadoSincronizado = '';

    public bool $solicitudFirmada = false;

    /** @var array<string, mixed> */
    #[Locked]
    public array $solicitudFirmaMetadata = [];

    // ── Lifecycle ─────────────────────────────────────────────────────────────────

    public function mount(?string $id = null): void
    {
        $this->cargarCatalogosControlados();
        $this->cargarDatosSolicitante();

        // Flujo de corrección: se abrió /deposito/{id}/corregir para subsanar un rechazo.
        if ($id !== null) {
            $this->iniciarCorreccion($id);

            return;
        }

        $borrador = SolicitudDepositoEloquentModel::where('investigador_id', (string) auth()->id())
            ->where('estado', EstadoSolicitudDeposito::EnBorrador->value)
            ->orderByDesc('updated_at')->first();

        if ($borrador) {
            try {
                $this->restaurarDesdeBorrador($borrador);
            } catch (\Throwable $e) {
                \Log::error('Error al restaurar borrador de depósito', [
                    'borrador_id' => $borrador->id,
                    'error' => $e->getMessage(),
                ]);
                // Reset total: evitar que el estado parcial (solicitudId asignado, paso=1)
                // permita que avanzarPaso1() sobreescriba el paso_actual real del borrador.
                $this->solicitudId = null;
                $this->borradorRestaurado = false;
                $this->dispatch('domain-error', message: 'No se pudo restaurar el borrador. Por favor, intenta nuevamente.');
            }

            return;
        }
    }

    private function cargarDatosSolicitante(): void
    {
        $this->cargoConsultor = (string) (auth()->user()->cargo ?? '');
        $this->institucionConsultor = (string) (auth()->user()->institucion ?? '');
        // El oficio se firma antes de adjuntar los permisos. El titular y el
        // cargo deben declararse expresamente, incluso si coinciden con la cuenta.
        $this->solicitudNombrePermiso = '';
        $this->solicitudCargo = '';
        $this->solicitudCorreo = (string) auth()->user()->email;
        $this->solicitudInstitucion = (string) (DB::table('usuarios.instituciones_catalogo')->where('activo', true)
            ->whereRaw('lower(nombre) = lower(?)', [trim($this->institucionConsultor)])->value('nombre') ?? '');
        if ($this->institucionConsultor !== '' && ! DB::table('usuarios.instituciones_catalogo')
            ->where('nombre', $this->institucionConsultor)->where('activo', true)->exists()) {
            $this->institucionConsultor = '';
        }
    }

    /**
     * Defensa en profundidad para cada petición Livewire posterior al montaje.
     * Los identificadores también están bloqueados, pero esta verificación evita
     * que cualquier operación confíe únicamente en el estado hidratado del cliente.
     */
    public function hydrate(): void
    {
        if ($this->solicitudId === null) {
            return;
        }

        $esPropia = SolicitudDepositoEloquentModel::query()
            ->whereKey($this->solicitudId)
            ->where('investigador_id', (string) auth()->id())
            ->exists();
        abort_unless($esPropia, 404);

        if ($this->matrizId !== null) {
            $matrizPertenece = MatrizEspeciesEloquentModel::query()
                ->whereKey($this->matrizId)
                ->where('solicitud_id', $this->solicitudId)
                ->exists();
            abort_unless($matrizPertenece, 404);
        }
    }

    /**
     * Abre una solicitud devuelta para corrección (subsanable) y rehidrata el wizard.
     * La solicitud se edita EN SU SITIO, conservando su estado "Requiere Corrección"
     * (no se convierte en borrador), para no perder trazabilidad en "Mis depósitos".
     * Solo al reenviar pasa a "Pendiente de Revisión".
     */
    private function iniciarCorreccion(string $id): void
    {
        $model = SolicitudDepositoEloquentModel::where('id', $id)
            ->where('investigador_id', (string) auth()->id())
            ->firstOrFail();

        if (! in_array($model->estado, [
            EstadoSolicitudDeposito::RequiereCorreccion->value,
            EstadoSolicitudDeposito::EnBorrador->value,
        ], true)) {
            $this->presentarEstadoPersistido($model);

            return;
        }

        $this->modoCorreccion = true;
        $this->comentarioCurador = (string) ($model->comentario_curador ?? '');

        $this->restaurarDesdeBorrador($model);
    }

    public function updatedProvincia(): void
    {
        $this->localidadOrigenCodigo = '';
        $this->localidad = '';
        $this->busquedaLocalidadOrigen = '';
    }

    public function seleccionarProvincia(string $provincia): void
    {
        $permitidas = array_column(CatalogoTerritorialEcuador::provincias(), 'nombre');
        $seleccion = in_array($provincia, $permitidas, true) ? $provincia : '';
        if ($seleccion === $this->provincia) {
            return;
        }
        $this->provincia = $seleccion;
        $this->localidadOrigenCodigo = '';
        $this->localidad = '';
        $this->busquedaLocalidadOrigen = '';
        $this->invalidarProgresoOrigen();
    }

    public function seleccionarLocalidadOrigen(string $codigo): void
    {
        $fila = CatalogoLocalidadesEcuador::buscar($this->provincia, $codigo);
        if ($fila === null) {
            throw ValidationException::withMessages(['localidad' => 'Selecciona una localidad activa del catálogo INEC.']);
        }
        if ($codigo === $this->localidadOrigenCodigo) {
            return;
        }
        $this->localidad = $fila->nombre;
        $this->localidadOrigenCodigo = $codigo;
        $this->invalidarProgresoOrigen();
    }

    public function registrarLocalidadOrigen(string $nombre): void
    {
        abort_unless($this->paso === 2 && SolicitudDepositoEloquentModel::query()->whereKey($this->solicitudId)
            ->where('investigador_id', (string) auth()->id())
            ->whereIn('estado', [EstadoSolicitudDeposito::EnBorrador->value, EstadoSolicitudDeposito::RequiereCorreccion->value])->exists(), 403);
        $this->seleccionarLocalidadOrigen(CatalogoLocalidadesEcuador::registrarDeclarada($this->provincia, $nombre));
    }

    public function updatedFinalidadActividad(): void
    {
        if ($this->finalidadActividad === 'Consultoría') {
            $this->situacionRegulatoria = 'Posee permisos del MAE';
        }
        $this->invalidarProgresoOrigen();
    }

    public function updatedSituacionRegulatoria(): void
    {
        $this->invalidarProgresoOrigen();
    }

    private function invalidarProgresoOrigen(): void
    {
        $this->pasosCompletados = array_values(array_filter($this->pasosCompletados, fn ($p) => $p < 2));
        $this->analisisDocumentalCompletado = false;
    }

    /** @return array{opciones: list<array{valor: string, etiqueta: string}>, hayMas: bool} */
    public function buscarLocalidadesOrigenLov(string $busqueda = '', int $pagina = 0): array
    {
        // El popup consulta sólo el catálogo de esta provincia, sin guardar ni revalidar el formulario.
        $this->skipRender();

        return CatalogoLocalidadesEcuador::paginaLov($this->provincia, $busqueda, $pagina);
    }

    public function buscarLocalidadesDatoLov(string $busqueda = '', int $pagina = 0): array
    {
        $this->skipRender();

        return CatalogoLocalidadesDeposito::paginaLov($this->provincia, $busqueda, $pagina);
    }

    public function guardarOrigenDesdeFormulario(string $provincia, string $localidad, string $situacion, string $finalidad = ''): void
    {
        $this->origenRecoleccion = 'Nacional (Ecuador)';
        $this->provincia = $provincia;
        $this->localidadOrigenCodigo = $localidad;
        $this->localidad = CatalogoLocalidadesEcuador::buscar($provincia, $localidad)?->nombre ?? '';
        $this->finalidadActividad = $finalidad;
        // Consultoría no presenta opciones de situación en el formulario.
        $this->situacionRegulatoria = $situacion === '' && $finalidad === 'Consultoría'
            ? 'Posee permisos del MAE'
            : $situacion;
        $this->guardarPasoDos(
            app(DeterminarDocumentacionRequeridaHandler::class),
            app(ActualizarOrigenSolicitudDepositoHandler::class),
        );
    }

    // ── Restauración de borrador ──────────────────────────────────────────────────

    private function restaurarDesdeBorrador(SolicitudDepositoEloquentModel $model): void
    {
        $oficio = RepresentanteSolicitud::paraOficio($model);
        $identidadActualizada = $oficio !== $model;
        $model = $oficio;
        $this->borradorRestaurado = true;
        $this->solicitudId = $model->id;
        $this->numeroSolicitud = $model->numero;
        $this->tipoTramite = $model->tipo_tramite;
        $oficioCompleto = collect([
            'solicitud_nombre_permiso', 'solicitud_cedula', 'solicitud_cargo',
            'solicitud_grupo', 'solicitud_proyecto', 'solicitud_institucion',
            'solicitud_correo', 'solicitud_oficio',
        ])->every(fn (string $campo) => filled($model->{$campo}));
        $this->solicitudFirmada = $oficioCompleto && $model->solicitud_firmada_en !== null
            && filled($model->solicitud_firmada_ruta) && filled($model->solicitud_firmada_sha256);
        $this->solicitudFirmaMetadata = $model->solicitud_firma_metadata ?? [];
        $this->solicitudNombrePermiso = (string) ($model->solicitud_nombre_permiso ?? $this->solicitudNombrePermiso);
        $this->solicitudCedula = (string) ($model->solicitud_cedula ?? '');
        $this->solicitudTipoIdentificacion = (string) ($model->solicitud_tipo_identificacion ?? 'cedula');
        $this->solicitudTexto = (string) ($model->solicitud_texto ?? '');
        $this->solicitudDocumentoVersion = (int) $model->solicitud_documento_version;
        $this->solicitudCargo = (string) ($model->solicitud_cargo ?? $this->solicitudCargo);
        $this->solicitudGrupo = (string) ($model->solicitud_grupo ?? '');
        $this->solicitudProyecto = (string) ($model->solicitud_proyecto ?? '');
        $this->solicitudInstitucion = (string) ($model->solicitud_institucion ?? $this->solicitudInstitucion);
        $this->solicitudCorreo = (string) ($model->solicitud_correo ?? $this->solicitudCorreo);
        $this->solicitudOficio = (string) ($model->solicitud_oficio ?? '');
        $this->solicitudCambiosPendientes = ! $oficioCompleto || $identidadActualizada;
        // Un borrador editable no debe mostrar errores antes de pulsar Generar PDF.
        // Para firmas existentes se conserva el control de vigencia del catálogo.
        if ($this->solicitudFirmada) {
            $reglas = $this->reglasSolicitud();
            $valores = [];
            foreach (array_keys($reglas) as $campo) {
                $valores[$campo] = $this->{$campo};
            }
            $validacion = Validator::make($valores, $reglas);
            if ($validacion->fails()) {
                // Reabrir no modifica el oficio ni elimina su PDF en R2.
                $this->solicitudOficioAnteriorFirmado = $this->solicitudFirmada;
                $this->solicitudCambiosPendientes = true;
                $this->solicitudFirmada = false;
                $this->setErrorBag($validacion->errors());
            }
        }

        $pasoGuardado = $model->paso_actual ?? 1;

        // Paso 2 data
        $this->origenRecoleccion = $model->origen_recoleccion ?? '';
        $this->situacionRegulatoria = $model->situacion_regulatoria ?? '';
        $this->provincia = $model->provincia_origen ?? '';
        $this->localidadOrigenCodigo = $model->localidad_origen_codigo ?? '';
        $this->finalidadActividad = $model->finalidad_actividad ?? '';
        if ($this->finalidadActividad === 'Consultoría' && $pasoGuardado <= 2) {
            $this->situacionRegulatoria = 'Posee permisos del MAE';
        }
        $this->localidad = (string) ($model->localidad ?? '');

        // Paso 3 data
        $this->documentosRequeridos = $model->documentos_requeridos ?? [];
        $this->documentosCargados = $model->documentos_cargados ?? [];
        $this->nombresArchivosOriginales = $model->nombres_archivos_originales ?? [];
        $this->documentosContenidoIncierto = array_keys(array_filter($model->validacion_previa_documentos ?? [],
            fn ($previa): bool => ($previa['revision_contenido']['confirmada_por_usuario'] ?? false) === true));
        $this->firmasElectronicas = $model->firmas_electronicas ?? [];
        $this->validacionArchivos = $model->validacion_archivos ?? [];

        // Si hay archivos cargados, verificar que aún existen en storage
        $this->documentosCargados = array_filter(
            $this->documentosCargados,
            fn (string $ruta) => app(ColaFirmasSolicitudR2::class)->documentoPendienteVigente($ruta)
                || app(AlmacenamientoDepositos::class)->existe($ruta)
        );

        // Limpiar originales de documentos cuyo archivo ya no existe
        $this->nombresArchivosOriginales = array_intersect_key(
            $this->nombresArchivosOriginales,
            $this->documentosCargados
        );

        if ($model->sin_documentacion) {
            $this->intervencionCuratoriaActiva = true;
        }

        // Solo reactivar polling si estaba en paso 3 (extracción en curso).
        // En paso 4+ la extracción ya fue procesada, no necesita polling.
        if ($pasoGuardado === 3 && in_array($model->extraccion_estado, ['en_cola', 'procesando'], true)) {
            $this->extraccionProcesando = true;
            $this->extraccionIniciadaEn = $model->updated_at->timestamp;
        }

        // Paso 4+ data
        if ($pasoGuardado >= 4 || $model->extraccion_estado === 'completada') {
            $this->datosExtraidos = $this->construirDatosExtraidos($model);
            $this->metadatosExtraccion = $model->extraccion_metadatos ?? [];
            $this->aplicarResultadosDocumentales($this->metadatosExtraccion);
            $this->datosFaltantes = $this->faltantesDeDatos($model);
            $this->datosIngresadosManualmente = $model->datos_ingresados_manualmente ?? [];

            // Eliminar faltantes obsoletos que ya no pertenecen al flujo actual
            // (ej. borradores extranjeros con campos nacionales en datos_faltantes).
            $this->datosFaltantes = array_values(
                array_filter($this->datosFaltantes, fn ($campo) => array_key_exists($campo, $this->datosExtraidos))
            );

            // Compatibilidad: borradores creados antes del commit 5265671 no incluyen
            // los campos cuantitativos en datos_faltantes. Agregarlos solo si pertenecen
            // al flujo actual y tienen valor null en BD.
            foreach (['N.º Individuos', 'N.º Morfoespecies', 'N.º Lotes'] as $campo) {
                if (array_key_exists($campo, $this->datosExtraidos)
                    && ! ReglaCantidadesMaterial::esValida(isset($this->datosExtraidos[$campo]) ? (string) $this->datosExtraidos[$campo] : null)
                    && ! in_array($campo, $this->datosFaltantes, true)) {
                    $this->datosFaltantes[] = $campo;
                }
            }

            $this->analisisDocumentalCompletado = $model->extraccion_estado === 'completada';
            $this->documentosProcesados = $model->documentos_procesados ?? [];

            if ($pasoGuardado >= 6) {
                $this->prepararRegistroNativoDesdeExpediente();
            }

            // Re-derivar estado documental
            $handlerDoc = app(ValidarDocumentacionInicialHandler::class);
            $outputDoc = ($handlerDoc)(new ValidarDocumentacionInicialInput(
                solicitudId: $this->solicitudId,
                provinciaOrigen: $this->provincia ?: null,
                documentosAdjuntos: $this->documentosCargados,
            ));
            $this->estadoDocumental = $outputDoc->estadoDocumental->value;
        }

        // Matriz de especies. Puede existir aunque el usuario haya retrocedido y
        // persistido un paso anterior; al reanudar debemos conservarla disponible.
        if ($model->matriz_id !== null) {
            $this->fuenteMatriz = ($model->extraccion_metadatos['matriz_fuente'] ?? '') === 'excel' ? 'excel' : 'manual';
            $this->matrizId = $model->matriz_id;
            $this->matrizCargada = true;

            $matrizRepo = app(MatrizEspeciesRepositoryInterface::class);
            $matriz = $matrizRepo->buscarPorId(MatrizEspeciesId::from($model->matriz_id));

            if ($matriz !== null) {
                $this->estadoMatriz = $matriz->estado()->value;
                $this->totalRegistros = count($matriz->registros());
                $this->camposDwCPresentes = array_keys($matriz->camposDwCPresentes());
                $this->archivoMatrizNombre = 'Matriz cargada';

                $this->registrosNativos = array_values(array_map(
                    fn ($registro): array => $registro->datosDwC(), $matriz->registros(),
                ));
                $this->registrosMatriz = $this->registrosNativos;
                if (count($this->registrosNativos) === 1) {
                    $fila = $this->registrosNativos[0];
                    $this->registroNativo = array_replace($this->registroNativo,
                        array_intersect_key($fila, $this->registroNativo));
                    $this->busquedaTaxon = (string) ($fila['scientificName'] ?? '');
                    $this->taxonSeleccionado = ['nombre' => $this->busquedaTaxon,
                        'rango' => $fila['taxonRank'] ?? '',
                        ...array_intersect_key($fila, array_flip(['taxonID', 'kingdom', 'phylum', 'class', 'order', 'family', 'genus', 'scientificNameAuthorship']))];
                }

                $catalogo = app(CatalogoCuraduriaPort::class);
                $this->camposDwCCriticos = $catalogo->camposCriticos($this->solicitudId ?? '');
                $this->camposDwCRecomendados = $catalogo->camposRecomendados($this->solicitudId ?? '');
                $this->camposDwCRecomendadosFaltantes = array_values(array_filter(
                    $this->camposDwCRecomendados,
                    fn (string $campo) => ! in_array($campo, $this->camposDwCPresentes, true)
                ));

                $editable = in_array($model->estado, [EstadoSolicitudDeposito::EnBorrador->value, EstadoSolicitudDeposito::RequiereCorreccion->value], true);
                $this->poblarEstadosRegistros($matriz, actualizar: $editable);
            }
        }

        // Restaurar paso y pasos completados
        $this->paso = ! $this->solicitudFirmada ? 0 : match ($pasoGuardado) {
            5 => 3,
            // El antiguo paso de identidad ya no tiene pantalla ni requisito.
            // Si un borrador heredado conserva datos pendientes, primero completarlos.
            6 => $this->datosFaltantes === [] ? 7 : 4,
            default => $pasoGuardado,
        };
        $completadosGuardados = $model->extraccion_metadatos['wizard_pasos_completados'] ?? null;
        $this->pasosCompletados = ! $this->solicitudFirmada ? [] : (is_array($completadosGuardados)
            ? array_values(array_filter($completadosGuardados, fn ($numero): bool => is_int($numero) && $numero > 0 && in_array($numero, self::PASOS_VISIBLES, true)))
            : $this->calcularPasosCompletados($this->paso));
        if ($pasoGuardado === 6 && $this->paso === 4) {
            $this->pasosCompletados = array_values(array_filter($this->pasosCompletados, fn (int $numero): bool => $numero < 4));
        }
        if ($this->paso === 3) {
            $this->actualizarFirmas();
        }
    }

    /** @return int[] */
    private function calcularPasosCompletados(int $pasoActual): array
    {
        $completados = [];
        foreach (self::PASOS_VISIBLES as $paso) {
            if ($paso > 0 && $paso < $pasoActual) {
                $completados[] = $paso;
            }
        }

        // Donación siempre tiene paso 2 como completado (se salta)
        if ($this->tipoTramite === TipoTramite::Donacion->value && ! in_array(2, $completados, true) && $pasoActual > 2) {
            $completados[] = 2;
            sort($completados);
        }

        return $completados;
    }

    /** @return array<string, string|null> */
    private function construirDatosExtraidos(SolicitudDepositoEloquentModel $model): array
    {
        if ($this->tipoTramite === TipoTramite::Deposito->value) {
            if ($this->origenRecoleccion === 'Exterior (Extranjero)') {
                return [
                    'N.º Investigación' => $model->nro_permiso_recoleccion,
                    'Grupo Animal' => $model->grupo_animal,
                    'Administración Política' => $model->provincia_origen,
                    'Localidad' => $model->localidad,
                    'N.º Individuos' => $model->nro_individuos !== null ? (string) $model->nro_individuos : null,
                ];
            }

            $datos = [
                'N.º Permiso Recolección' => $model->nro_permiso_recoleccion,
                'N.º Permiso Movilización' => $model->nro_permiso_movilizacion,
                'Grupo Animal' => $model->grupo_animal,
                'Provincia' => ($model->provincia_origen === 'Fuera de Pichincha') ? null : $model->provincia_origen,
                'Localidad' => $model->localidad,
                'N.º Individuos' => $model->nro_individuos !== null ? (string) $model->nro_individuos : null,
                'N.º Morfoespecies' => $model->nro_morfoespecies !== null ? (string) $model->nro_morfoespecies : null,
                'N.º Lotes' => $model->nro_lotes !== null ? (string) $model->nro_lotes : null,
            ];
            if (ReglaDocumentacionRequerida::sinPermisosNacionales(
                $model->tipo_tramite, $model->origen_recoleccion, $model->situacion_regulatoria,
            )) {
                unset($datos['N.º Permiso Recolección'], $datos['N.º Permiso Movilización']);
            }

            return $datos;
        }

        return [
            'Grupo Animal' => $model->grupo_animal,
            'Origen Donación' => $model->origen_donacion,
            'N.º Individuos' => $model->nro_individuos !== null ? (string) $model->nro_individuos : null,
            'N.º Morfoespecies' => $model->nro_morfoespecies !== null ? (string) $model->nro_morfoespecies : null,
            'N.º Lotes' => $model->nro_lotes !== null ? (string) $model->nro_lotes : null,
        ];
    }

    private function faltantesDeDatos(SolicitudDepositoEloquentModel $model): array
    {
        $camposResueltos = ['Localidad'];
        if ($model->grupoDeclaradoParaDeposito() !== null) {
            $camposResueltos[] = 'Grupo Animal';
        }

        return array_values(array_diff($model->datos_faltantes ?? [], $camposResueltos));
    }

    private function persistirEstadoWizard(): void
    {
        if ($this->solicitudId === null) {
            return;
        }

        if ($this->paso > 0 && ! $this->solicitudInicialFirmada()) {
            $this->paso = 0;
            $this->addError('solicitudFirmada', 'Firma la solicitud antes de continuar.');
        }

        $this->pasosCompletados = array_values(array_unique(array_filter(
            $this->pasosCompletados,
            fn ($numero): bool => is_int($numero) && $numero > 0 && in_array($numero, self::PASOS_VISIBLES, true),
        )));

        DB::transaction(function (): void {
            $modelo = SolicitudDepositoEloquentModel::query()->whereKey($this->solicitudId)
                ->where('investigador_id', (string) auth()->id())->lockForUpdate()->firstOrFail();
            $metadatos = $modelo->extraccion_metadatos ?? [];
            $metadatos['wizard_pasos_completados'] = $this->pasosCompletados;
            $metadatos['matriz_fuente'] = $this->fuenteMatriz;
            $modelo->forceFill(['paso_actual' => $this->paso, 'documentos_requeridos' => $this->documentosRequeridos,
                'matriz_id' => $this->matrizId, 'extraccion_metadatos' => $metadatos])->save();
        });
    }

    public function volverAPasoCompletado(int $numeroVisible): void
    {
        $destino = self::PASOS_VISIBLES[$numeroVisible] ?? null;
        if ($destino === null || $this->solicitudId === null || $this->paso >= 9) {
            return;
        }
        if ($destino === 8 && ($this->errorMatriz !== '' || array_filter($this->estadosRegistros, static fn (array $r): bool => ($r['advertencias'] ?? []) !== []) !== [])) {
            $this->mostrarToast('Corrige los errores de la matriz antes de continuar al envío.', 'error');

            return;
        }
        $modelo = SolicitudDepositoEloquentModel::query()->whereKey($this->solicitudId)
            ->where('investigador_id', (string) auth()->id())->firstOrFail();
        if (! in_array($modelo->estado, [EstadoSolicitudDeposito::EnBorrador->value, EstadoSolicitudDeposito::RequiereCorreccion->value], true)) {
            return;
        }
        if (! $this->solicitudInicialFirmada() || ($destino !== 0 && ! in_array($destino, $this->pasosCompletados, true))) {
            $this->mostrarToast('Ese paso todavía no está completado.', 'warning');

            return;
        }
        if ($this->extraccionProcesando) {
            $this->mostrarToast('Espera a que termine el análisis de los documentos.', 'warning');

            return;
        }
        $this->paso = $destino;
        $this->resetErrorBag();
        $this->dispatch('close-toast');
        $this->persistirEstadoWizard();
    }

    private function solicitudInicialFirmada(): bool
    {
        if ($this->solicitudId === null || $this->solicitudCambiosPendientes) {
            return false;
        }

        $consulta = SolicitudDepositoEloquentModel::query()
            ->whereKey($this->solicitudId)
            ->where('investigador_id', (string) auth()->id())
            ->whereNotNull('solicitud_firmada_en')
            ->whereNotNull('solicitud_firmada_ruta')
            ->whereNotNull('solicitud_firmada_sha256');
        foreach ([
            'solicitud_nombre_permiso', 'solicitud_cedula', 'solicitud_cargo',
            'solicitud_grupo', 'solicitud_proyecto', 'solicitud_institucion',
            'solicitud_correo', 'solicitud_oficio',
        ] as $campo) {
            $consulta->whereNotNull($campo)->where($campo, '<>', '');
        }

        return $consulta->exists();
    }

    public function descartarBorrador(): void
    {
        if ($this->solicitudId !== null) {
            $borrador = SolicitudDepositoEloquentModel::query()
                ->whereKey($this->solicitudId)
                ->where('investigador_id', (string) auth()->id())
                ->where('estado', EstadoSolicitudDeposito::EnBorrador->value)
                ->firstOrFail();

            app(EliminarBorradorConArchivos::class)($borrador);
        }

        $this->reset();
        $this->resetErrorBag();
        $this->borradorRestaurado = false;
        $this->cargarCatalogosControlados();
        $this->cargarDatosSolicitante();
        $this->dispatch('close-toast');
    }

    // ── Paso 1 ────────────────────────────────────────────────────────────────────

    private function reglasSolicitud(): array
    {
        return ReglasSolicitudDeposito::obtener($this->solicitudTipoIdentificacion);
    }

    public function camposSolicitudBloqueados(): bool
    {
        return $this->solicitudId !== null && SolicitudDepositoEloquentModel::query()
            ->whereKey($this->solicitudId)->where('investigador_id', (string) auth()->id())
            ->whereNotNull('solicitud_firmada_en')->exists();
    }

    private const CAMPOS_OFICIO = [
        'solicitudNombrePermiso', 'solicitudTipoIdentificacion', 'solicitudCedula',
        'solicitudCargo', 'solicitudGrupo', 'solicitudProyecto', 'solicitudInstitucion',
        'solicitudCorreo', 'solicitudOficio',
    ];

    private const MENSAJES_OFICIO = [
        'required' => 'Campo obligatorio.',
        'email' => 'Ingresa un correo electrónico válido.',
        'exists' => 'Selecciona una opción vigente de la lista.',
        'in' => 'Selecciona una opción de la lista.',
        'max.string' => 'Usa como máximo :max caracteres.',
    ];

    public function updating(string $propiedad): void
    {
        // Livewire aplica todos los valores de una petición antes de llamar a updated().
        // No autoguardar un segundo campo que aún no haya pasado su propia regla.
        if ($this->paso === 0 && in_array($propiedad, self::CAMPOS_OFICIO, true)) {
            $this->solicitudCamposPendientes[$propiedad] = true;
            if ($propiedad === 'solicitudTipoIdentificacion') {
                $this->solicitudCamposPendientes['solicitudCedula'] = true;
            }
        }
    }

    /** Autoguarda al salir del campo; nunca conserva una firma para datos modificados. */
    public function updated(string $propiedad): void
    {
        if ($this->paso !== 0 || ! in_array($propiedad, self::CAMPOS_OFICIO, true)) {
            return;
        }
        $this->resetValidation();
        if ($this->solicitudId !== null) {
            $modelo = SolicitudDepositoEloquentModel::query()->whereKey($this->solicitudId)
                ->where('investigador_id', (string) auth()->id())->firstOrFail();
            abort_unless(in_array($modelo->estado, [EstadoSolicitudDeposito::EnBorrador->value, EstadoSolicitudDeposito::RequiereCorreccion->value], true), 409, 'La solicitud ya fue enviada.');
            if ($modelo->solicitud_firmada_en !== null) {
                unset($this->solicitudCamposPendientes[$propiedad]);
                $this->{$propiedad} = (string) $modelo->{Str::snake($propiedad)};
                $this->addError($propiedad, 'El PDF ya está firmado. Elimina el borrador para cambiar sus datos.');

                return;
            }
            if (! $this->solicitudCambiosPendientes && trim((string) $modelo->{Str::snake($propiedad)}) === trim($this->{$propiedad})) {
                unset($this->solicitudCamposPendientes[$propiedad]);
                return;
            }
        }
        $reglas = $this->reglasSolicitud();
        $this->solicitudCambiosPendientes = true;
        if ($this->solicitudId !== null) {
            $this->firmaInvalidadaPorEdicion = app(InvalidarFirmaSolicitud::class)($this->solicitudId, (string) auth()->id())
                || $this->firmaInvalidadaPorEdicion;
        }
        $this->solicitudFirmada = false;
        $this->solicitudOficioAnteriorFirmado = false;
        // No lanzar una excepción de actualización que interrumpa el clic en
        // Generar PDF cuando el último blur y el botón llegan en una petición.
        $validacion = Validator::make([$propiedad => $this->{$propiedad}], [$propiedad => $reglas[$propiedad]], self::MENSAJES_OFICIO);
        if ($validacion->fails()) {
            $this->setErrorBag($validacion->errors());

            return;
        }
        unset($this->solicitudCamposPendientes[$propiedad]);
        if ($this->solicitudTipoIdentificacion === 'ruc'
            && ($this->solicitudIdentificacionConsulta['estado'] ?? null) === 'no_encontrado'
            && $this->solicitudIdentificacionConsultada === ('ruc:'.trim($this->solicitudCedula))) {
            return;
        }
        if ($this->solicitudCamposPendientes === [] && collect(self::CAMPOS_OFICIO)->every(fn ($campo): bool => filled($this->{$campo}))) {
            $this->persistirDatosSolicitudInicial(app(RegistrarSolicitudDepositoHandler::class), $this->only(array_keys($reglas)));
        }
    }

    public function consultarIdentificacionOficial(): void
    {
        $numero = trim($this->solicitudCedula);
        $this->validateOnly('solicitudCedula', $this->reglasSolicitud());
        $clave = $this->solicitudTipoIdentificacion.':'.$numero;
        if ($this->solicitudIdentificacionConsultada === $clave) {
            return;
        }
        $this->solicitudIdentificacionConsulta = $this->solicitudTipoIdentificacion === 'ruc'
            ? app(ConsultaRucSri::class)->consultar($numero)
            : ['estado' => $this->solicitudTipoIdentificacion === 'cedula' ? 'cedula_local_valida' : 'pasaporte_formato_valido'];
        $this->solicitudIdentificacionConsultada = $clave;
        if (($this->solicitudIdentificacionConsulta['estado'] ?? null) === 'no_encontrado') {
            $this->addError('solicitudCedula', 'El RUC no consta en la consulta oficial del SRI. Revisa el número.');
        }
        $estadoConsulta = $this->solicitudIdentificacionConsulta['estado'] ?? '';
        $avisoConsulta = match ($estadoConsulta) {
            'verificado' => 'RUC verificado en el SRI: '.($this->solicitudIdentificacionConsulta['razon_social'] ?? '').' · '.($this->solicitudIdentificacionConsulta['estado_ruc'] ?? '').'.',
            'no_disponible' => 'No se pudo consultar el SRI en este momento.',
            'cedula_local_valida' => 'Formato de cédula válido.',
            'pasaporte_formato_valido' => 'Formato de pasaporte correcto.',
            default => '',
        };
        if ($avisoConsulta !== '') {
            $this->mostrarToast($avisoConsulta, $estadoConsulta === 'no_disponible' ? 'warning' : 'success');
        }
    }

    public function textoSolicitudSugerido(): string
    {
        return TextoSolicitudDeposito::redactar(
            new SolicitudDepositoEloquentModel([
                'solicitud_nombre_permiso' => $this->solicitudNombrePermiso,
                'solicitud_texto' => $this->solicitudTexto,
                'solicitud_tipo_identificacion' => $this->solicitudTipoIdentificacion,
                'solicitud_cedula' => $this->solicitudCedula,
                'solicitud_cargo' => $this->solicitudCargo,
                'solicitud_grupo' => $this->solicitudGrupo,
                'solicitud_proyecto' => $this->solicitudProyecto,
            ]),
        );
    }

    public function guardarSolicitudInicial(RegistrarSolicitudDepositoHandler $registrar): void
    {
        try {
            $datos = $this->validate($this->reglasSolicitud(), self::MENSAJES_OFICIO);
        } catch (ValidationException $error) {
            $this->solicitudCamposPendientes = array_fill_keys($error->validator->errors()->keys(), true);
            $this->solicitudCambiosPendientes = true;
            throw $error;
        }
        $this->consultarIdentificacionOficial();
        if (($this->solicitudIdentificacionConsulta['estado'] ?? null) === 'no_encontrado') {
            throw ValidationException::withMessages(['solicitudCedula' => 'El RUC no consta en la consulta oficial del SRI. Revisa el número.']);
        }

        $this->solicitudCamposPendientes = [];
        $this->persistirDatosSolicitudInicial($registrar, $datos);
    }

    public function pdfSolicitudGenerado(): bool
    {
        if ($this->solicitudFirmada) {
            return true;
        }
        if ($this->solicitudId === null || $this->solicitudCambiosPendientes) {
            return false;
        }
        $modelo = SolicitudDepositoEloquentModel::query()->whereKey($this->solicitudId)
            ->where('investigador_id', (string) auth()->id())->firstOrFail();

        return app(GeneradorPdfSolicitudDeposito::class)->estaGenerado($modelo);
    }

    public function visualizarPdfSolicitud(GeneradorPdfSolicitudDeposito $generador): void
    {
        if ($this->solicitudFirmada) {
            $this->mostrarVistaPdfSolicitud = true;

            return;
        }
        if ($this->solicitudId !== null && ! $this->solicitudCambiosPendientes) {
            $modelo = SolicitudDepositoEloquentModel::query()->whereKey($this->solicitudId)
                ->where('investigador_id', (string) auth()->id())->firstOrFail();
            $generador->generar($modelo);
        }
        $this->mostrarVistaPdfSolicitud = true;
    }

    public function generarPdfSolicitud(RegistrarSolicitudDepositoHandler $registrar, GeneradorPdfSolicitudDeposito $generador): void
    {
        if ($this->solicitudFirmada) {
            return;
        }
        $this->guardarSolicitudInicial($registrar);
        $this->visualizarPdfSolicitud($generador);
    }

    private function persistirDatosSolicitudInicial(RegistrarSolicitudDepositoHandler $registrar, array $datos): void
    {

        if ($this->solicitudId === null) {
            $this->tipoTramite = TipoTramite::Deposito->value;
            $output = $registrar(new RegistrarSolicitudDepositoInput(
                investigadorId: (string) auth()->id(),
                tipoTramite: $this->tipoTramite,
            ));
            $this->solicitudId = $output->id;
            $this->numeroSolicitud = $output->numero;
        }

        $campos = [
            'solicitud_nombre_permiso' => trim($datos['solicitudNombrePermiso']),
            'solicitud_cedula' => trim($datos['solicitudCedula']),
            'solicitud_tipo_identificacion' => $datos['solicitudTipoIdentificacion'],
            'solicitud_texto' => trim($datos['solicitudTexto'] ?? ''),
            'solicitud_cargo' => trim($datos['solicitudCargo']),
            'solicitud_grupo' => trim($datos['solicitudGrupo']),
            'solicitud_proyecto' => trim($datos['solicitudProyecto']),
            'solicitud_institucion' => trim($datos['solicitudInstitucion']),
            'solicitud_correo' => $datos['solicitudCorreo'],
            'solicitud_oficio' => trim($datos['solicitudOficio'] ?? ''),
        ];
        $rutaAnterior = DB::transaction(function () use ($campos): ?string {
            $modelo = SolicitudDepositoEloquentModel::query()
                ->whereKey($this->solicitudId)
                ->where('investigador_id', (string) auth()->id())
                ->lockForUpdate()->firstOrFail();
            abort_unless(in_array($modelo->estado, [
                EstadoSolicitudDeposito::EnBorrador->value,
                EstadoSolicitudDeposito::RequiereCorreccion->value,
            ], true), 409, 'La solicitud ya fue enviada y no admite cambios en el oficio.');

            $cambio = false;
            foreach ($campos as $campo => $valor) {
                if (trim((string) ($modelo->{$campo} ?? '')) !== trim((string) $valor)) {
                    $cambio = true;
                    break;
                }
            }

            $rutaAnterior = null;
            $estadoFirma = [];
            if ($cambio && $modelo->solicitud_firmada_en !== null) {
                throw ValidationException::withMessages(['solicitudFirmada' => 'El PDF ya está firmado. Elimina el borrador para cambiar sus datos.']);
            }
            if ($cambio) {
                $rutaAnterior = $modelo->solicitud_firmada_ruta;
                $oficioPrevio = filled($rutaAnterior);
                // El tipo por defecto no significa que ya existiera un oficio.
                foreach (array_diff(array_keys($campos), ['solicitud_tipo_identificacion']) as $campo) {
                    $oficioPrevio = $oficioPrevio || filled($modelo->{$campo});
                }
                $estadoFirma = [
                    'solicitud_documento_version' => (int) $modelo->solicitud_documento_version + ($oficioPrevio && ! $this->firmaInvalidadaPorEdicion ? 1 : 0),
                    'solicitud_firmada_ruta' => null,
                    'solicitud_firmada_sha256' => null,
                    'solicitud_firmada_en' => null,
                    'solicitud_firma_metadata' => [],
                ];
            }
            $modelo->forceFill($campos + $estadoFirma + ['paso_actual' => 0])->save();

            return is_string($rutaAnterior) ? $rutaAnterior : null;
        });
        if ($rutaAnterior !== null && $rutaAnterior !== '') {
            try {
                app(AlmacenamientoDepositos::class)->eliminar($rutaAnterior);
            } catch (\Throwable $error) {
                Log::warning('No se pudo retirar un oficio firmado ya invalidado', [
                    'solicitud_id' => $this->solicitudId,
                    'error_tipo' => $error::class,
                ]);
            }
        }
        $this->solicitudFirmada = $this->solicitudInicialFirmada();
        $this->solicitudDocumentoVersion = (int) SolicitudDepositoEloquentModel::findOrFail($this->solicitudId)->solicitud_documento_version;
        $this->solicitudCambiosPendientes = false;
        $this->firmaInvalidadaPorEdicion = false;
        $this->resetValidation('solicitudFirmada');
        $this->borradorRestaurado = true;
    }

    public function continuarDesdeSolicitud(): void
    {
        try {
            $this->validate($this->reglasSolicitud());
        } catch (ValidationException $e) {
            $this->solicitudCambiosPendientes = true;
            $this->solicitudFirmada = false;
            throw $e;
        }
        $modelo = $this->solicitudId === null ? null : SolicitudDepositoEloquentModel::query()
            ->whereKey($this->solicitudId)->where('investigador_id', (string) auth()->id())->first();
        if (! $this->solicitudInicialFirmada()) {
            $this->addError('solicitudFirmada', 'Genera y firma electrónicamente la solicitud antes de continuar.');

            return;
        }
        foreach ([
            'solicitud_nombre_permiso' => $this->solicitudNombrePermiso,
            'solicitud_cedula' => $this->solicitudCedula,
            'solicitud_tipo_identificacion' => $this->solicitudTipoIdentificacion,
            'solicitud_texto' => $this->solicitudTexto,
            'solicitud_cargo' => $this->solicitudCargo,
            'solicitud_grupo' => $this->solicitudGrupo,
            'solicitud_proyecto' => $this->solicitudProyecto,
            'solicitud_institucion' => $this->solicitudInstitucion,
            'solicitud_correo' => $this->solicitudCorreo,
            'solicitud_oficio' => $this->solicitudOficio,
        ] as $campo => $valor) {
            if (trim((string) $modelo->{$campo}) !== trim($valor)) {
                $this->addError('solicitudFirmada', 'Espera el autoguardado y firma la versión actual del oficio para continuar.');

                return;
            }
        }
        $this->solicitudFirmada = true;
        $this->paso = 1;
        $this->persistirEstadoWizard();
    }

    public function confirmarSolicitudFirmada(): void
    {
        $this->solicitudFirmada = ! $this->solicitudCambiosPendientes && $this->solicitudInicialFirmada();
        if ($this->solicitudFirmada) {
            $this->resetValidation('solicitudFirmada');
        }
    }

    public function solicitudR2Confirmada(): bool
    {
        if (! $this->solicitudFirmada || $this->solicitudId === null) {
            return false;
        }
        $modelo = SolicitudDepositoEloquentModel::query()->whereKey($this->solicitudId)
            ->where('investigador_id', (string) auth()->id())->first();
        if ($modelo?->solicitud_firmada_en === null) {
            return false;
        }
        $registro = app(ColaFirmasSolicitudR2::class)->registro($modelo);

        return $registro === null || $registro->estado === 'confirmado';
    }

    public function avanzarPaso1(RegistrarSolicitudDepositoHandler $registrar): void
    {
        $firmada = $this->solicitudInicialFirmada();
        if (! $firmada) {
            $this->paso = 0;
            $this->addError('solicitudFirmada', 'Firma la solicitud antes de elegir la modalidad del trámite.');

            return;
        }
        if (empty($this->tipoTramite)) {
            $this->addError('tipoTramite', 'Selecciona un tipo de trámite para continuar.');

            return;
        }

        // Crear registro en BD si aún no existe
        if ($this->solicitudId === null) {
            $output = ($registrar)(new RegistrarSolicitudDepositoInput(
                investigadorId: (string) auth()->id(),
                tipoTramite: $this->tipoTramite,
            ));
            $this->solicitudId = $output->id;
            $this->numeroSolicitud = $output->numero;
        } else {
            // El usuario regresó al paso 1 y puede haber cambiado el tipo: sincronizar en BD.
            $tipoAnterior = SolicitudDepositoEloquentModel::whereKey($this->solicitudId)
                ->where('investigador_id', (string) auth()->id())->value('tipo_tramite');
            SolicitudDepositoEloquentModel::where('id', $this->solicitudId)
                ->where('investigador_id', (string) auth()->id())
                ->update(['tipo_tramite' => $this->tipoTramite]);

            // Un cambio real de trámite invalida su documentación posterior.
            if ($tipoAnterior !== $this->tipoTramite) {
                $this->pasosCompletados = array_values(
                    array_filter($this->pasosCompletados, fn ($p) => $p < 2)
                );
                $this->documentosRequeridos = [];
                $this->analisisDocumentalCompletado = false;
            }
        }

        $this->pasosCompletados = array_values(array_unique([...$this->pasosCompletados, 1]));

        if ($this->tipoTramite === TipoTramite::Donacion->value) {
            // La solicitud y la declaración de cesión se generan dentro de HubDigital;
            // no se obliga al ciudadano a editar plantillas fuera del sistema.
            $this->documentosRequeridos = [];
            $this->pasosCompletados = array_values(array_unique([...$this->pasosCompletados, 2]));
            $this->paso = 3;
            $this->persistirEstadoWizard();

            return;
        }

        $this->paso = 2;
        $this->persistirEstadoWizard();
    }

    // ── Paso 2 ────────────────────────────────────────────────────────────────────

    /**
     * Valida y guarda la información del paso 2.
     */
    public function guardarPasoDos(
        DeterminarDocumentacionRequeridaHandler $determinar,
        ActualizarOrigenSolicitudDepositoHandler $actualizar,
    ): void {
        $this->origenRecoleccion = 'Nacional (Ecuador)';
        if ($this->situacionRegulatoria !== ''
            && ! in_array($this->situacionRegulatoria, ['Posee permisos del MAE', 'Sin permisos del MAE'], true)) {
            throw ValidationException::withMessages(['situacionRegulatoria' => 'Selecciona una situación regulatoria válida.']);
        }
        $rules = [
            'origenRecoleccion' => 'required|string',
            'situacionRegulatoria' => 'required|string',
            'finalidadActividad' => ['required', Rule::in(['Investigación', 'Consultoría'])],
        ];

        $messages = [
            'origenRecoleccion.required' => 'Selecciona la procedencia de los especímenes.',
            'situacionRegulatoria.required' => 'Selecciona la situación regulatoria.',
        ];

        if ($this->origenRecoleccion === 'Nacional (Ecuador)') {
            $rules['provincia'] = ['required', 'string', Rule::in(array_column(CatalogoTerritorialEcuador::provincias(), 'nombre'))];
            $rules['localidad'] = 'required|string|max:'.CatalogoLocalidadesDeposito::MAXIMO_CARACTERES;
            $rules['localidadOrigenCodigo'] = 'required|string|max:100';
            $messages['localidad.required'] = 'Selecciona o registra una localidad de la provincia.';
            $messages['provincia.required'] = 'Selecciona la provincia de recolección.';
        }

        $this->validate($rules, $messages);

        if ($this->finalidadActividad === 'Consultoría' && $this->situacionRegulatoria === 'Sin permisos del MAE') {
            throw ValidationException::withMessages(['situacionRegulatoria' => 'La consultoría requiere permisos de recolección y movilización.']);
        }
        $localidadInec = CatalogoLocalidadesEcuador::buscar($this->provincia, $this->localidadOrigenCodigo);
        if ($localidadInec === null) {
            throw ValidationException::withMessages(['localidad' => 'Selecciona una localidad activa de esta provincia.']);
        }
        $this->localidad = $localidadInec->nombre;

        $output = ($determinar)(new DeterminarDocumentacionRequeridaInput(
            tipoTramite: $this->tipoTramite,
            origenRecoleccion: $this->origenRecoleccion,
            situacionRegulatoria: $this->situacionRegulatoria,
            provinciaOrigen: $this->provincia ?: null,
            finalidadActividad: $this->finalidadActividad,
        ));

        $this->documentosRequeridos = $output->documentosRequeridos;

        $anterior = SolicitudDepositoEloquentModel::query()->whereKey($this->solicitudId)
            ->where('investigador_id', (string) auth()->id())->firstOrFail();
        if ($anterior->provincia_origen !== ($this->provincia ?: null)
            || $anterior->localidad_origen_codigo !== ($this->localidadOrigenCodigo ?: null)
            || ($anterior->localidad ?? '') !== $this->localidad
            || $anterior->situacion_regulatoria !== $this->situacionRegulatoria
            || $anterior->finalidad_actividad !== $this->finalidadActividad) {
            $this->pasosCompletados = array_values(array_filter($this->pasosCompletados, fn ($p) => $p < 3));
            $this->analisisDocumentalCompletado = false;
        }

        // Persistir datos de origen en BD
        ($actualizar)(new ActualizarOrigenSolicitudDepositoInput(
            solicitudId: $this->solicitudId,
            origenRecoleccion: $this->origenRecoleccion,
            situacionRegulatoria: $this->situacionRegulatoria,
            provinciaOrigen: $this->provincia ?: null,
            localidadOrigenCodigo: $this->localidadOrigenCodigo ?: null,
            localidad: $this->localidad ?: null,
            finalidadActividad: $this->finalidadActividad,
        ));

        $this->pasosCompletados = array_values(array_unique([...$this->pasosCompletados, 2]));
        $this->paso = 3;
        $this->persistirEstadoWizard();
        $this->actualizarFirmas();
        $actual = SolicitudDepositoEloquentModel::query()->findOrFail($this->solicitudId);
        $this->localidad = (string) ($actual->localidad ?? '');
        $this->solicitudFirmada = filled($actual->solicitud_firmada_ruta);
        $this->solicitudFirmaMetadata = $actual->solicitud_firma_metadata ?? [];
    }

    // ── Paso 3 – File upload lifecycle hooks ──────────────────────────────────────

    public function updatedArchivoFormatoDeposito(): void
    {
        $this->registrarDocumentoCargado('archivoFormatoDeposito', 'Formato solicitud depósito', $this->archivoFormatoDeposito);
    }

    public function updatedArchivoFormatoDonacion(): void
    {
        $this->registrarDocumentoCargado('archivoFormatoDonacion', 'Formato solicitud donación', $this->archivoFormatoDonacion);
    }

    /**
     * Hook que se ejecuta al cargar la autorización del MAE.
     */
    public function updatedArchivoAutorizacionMae(): void
    {
        $this->registrarDocumentoCargado('archivoAutorizacionMae', 'Copia de la autorización de recolección (MAE)', $this->archivoAutorizacionMae);
    }

    public function updatedArchivoPermisoMovilizacion(): void
    {
        $this->registrarDocumentoCargado('archivoPermisoMovilizacion', 'Copia del permiso de movilización', $this->archivoPermisoMovilizacion);
    }

    public function updatedArchivoCartaJustificacion(): void
    {
        $this->registrarDocumentoCargado(
            'archivoCartaJustificacion',
            'Documento de explicación de motivos y/o carta de justificación (institucional o personal)',
            $this->archivoCartaJustificacion
        );
    }

    public function updatedArchivoCartaProcedencia(): void
    {
        $this->registrarDocumentoCargado(
            'archivoCartaProcedencia',
            'Documento de procedencia de los especimenes',
            $this->archivoCartaProcedencia
        );
    }

    public function updatedArchivoCartaCesion(): void
    {
        $this->registrarDocumentoCargado('archivoCartaCesion', 'Carta de cesión de derechos / origen lícito', $this->archivoCartaCesion);
    }

    private function registrarDocumentoCargado(string $propiedad, string $nombre, mixed $archivo, bool $confirmarContenidoIncierto = false): void
    {
        if ($archivo === null) {
            return;
        }

        try {
            $this->validate(
                [$propiedad => 'file|mimes:pdf|extensions:pdf|max:10240'],
                [
                    "{$propiedad}.mimes" => "Solo se aceptan archivos PDF para \"{$nombre}\".",
                    "{$propiedad}.extensions" => 'El archivo debe tener extensión .pdf.',
                    "{$propiedad}.max" => 'El archivo no debe superar los 10 MB.',
                    "{$propiedad}.uploaded" => 'No se pudo cargar el PDF. Su tamaño máximo es de 10 MB.',
                ]
            );

            $previo = SolicitudDepositoEloquentModel::query()->whereKey($this->solicitudId)
                ->where('investigador_id', (string) auth()->id())->firstOrFail();
            abort_unless(in_array($previo->estado, [EstadoSolicitudDeposito::EnBorrador->value, EstadoSolicitudDeposito::RequiereCorreccion->value], true), 409, 'La solicitud ya no admite cambios de documentos.');
            abort_unless(in_array($nombre, $previo->documentos_requeridos ?? [], true), 422);
            $provinciaAlIniciar = $previo->provincia_origen;
            $comprobacion = app(ValidacionPreviaDocumentoDeposito::class)->validar(
                $archivo->getRealPath(), $nombre, ['titular' => $previo->solicitud_nombre_permiso, 'proyecto' => $previo->solicitud_proyecto],
                confirmarContenidoIncierto: $confirmarContenidoIncierto,
            );
            if (isset($comprobacion['revision_contenido'])) {
                $comprobacion['revision_contenido'] += ['confirmada_por' => (string) auth()->id(), 'confirmada_en' => now()->toIso8601String()];
            }
            // Comprueba los bytes locales ya inspeccionados, antes de R2.
            $inicioFirma = microtime(true);
            $comprobacion['firma_estado'] = app(ValidacionFirmaElectronicaPort::class)->verificarFirma($archivo->getRealPath())->value;
            $comprobacion['firma_duracion_ms'] = (int) round((microtime(true) - $inicioFirma) * 1000);
            $encolarR2 = (bool) config('deposit-storage.signature_async', false);
            $guardado = $encolarR2
                ? ['ruta' => 'depositos/'.$this->solicitudId.'/'.Str::uuid().'.pdf', 'sha256' => hash_file('sha256', $archivo->getRealPath())]
                : app(AlmacenamientoDepositos::class)->guardarArchivoConHuella($archivo, 'depositos/'.$this->solicitudId);
            $ruta = $guardado['ruta'];
            if (! hash_equals($comprobacion['sha256'], $guardado['sha256'])) {
                if (! $encolarR2) {
                    app(AlmacenamientoDepositos::class)->eliminar($ruta);
                }
                throw new DocumentoDepositoRechazado('pdf_inseguro', 'El archivo cambió después de comprobarlo.');
            }
        } catch (ValidationException $error) {
            $mensaje = (string) collect($error->errors())->flatten()->first();
            $this->reset($propiedad);
            $this->rechazosDocumentos[$nombre] = ['estado' => 'formato_invalido', 'mensaje' => $mensaje];
            $this->addError($propiedad, $mensaje);
            $this->dispatch('documento-rechazado', propiedad: $propiedad, estado: 'formato_invalido', mensaje: $mensaje);
            $this->mostrarToast($mensaje, 'warning');

            return;
        } catch (\InvalidArgumentException $error) {
            $incierto = $error instanceof DocumentoDepositoRechazado && $error->estado === 'contenido_incierto';
            if ($incierto) {
                $this->confirmacionContenidoPendiente = ['propiedad' => $propiedad, 'nombre' => $nombre,
                    'solicitud_id' => $this->solicitudId, 'archivo_temporal' => $archivo->getFilename(),
                    'sha256' => hash_file('sha256', $archivo->getRealPath()), 'creada_en' => time(), 'motivo' => $error->getMessage()];
                $this->modal('confirmar-contenido-incierto')->show();
            } else {
                $this->reset($propiedad);
            }
            $this->rechazosDocumentos[$nombre] = [
                'estado' => $error instanceof DocumentoDepositoRechazado ? $error->estado : 'pdf_inseguro',
                'mensaje' => $error->getMessage(),
            ];
            $this->addError($propiedad, $error->getMessage());
            $this->dispatch('documento-rechazado', propiedad: $propiedad,
                estado: $this->rechazosDocumentos[$nombre]['estado'], mensaje: $error->getMessage());
            if (! $incierto) {
                $this->mostrarToast($error->getMessage(), 'warning');
            }

            return;
        }
        $this->extraccionProcesando = false;
        $this->documentosProcesados = [];
        $this->analisisDocumentalCompletado = false;
        $this->pasosCompletados = array_values(array_filter($this->pasosCompletados, fn ($p) => $p < 3));
        $this->estadoValidacionContenido = '';
        $this->erroresDocumentales = [];
        $this->advertenciasDocumentales = [];
        try {
            [$documentosActualizados, $nombresActualizados, $rutaAnterior, $firmas, $validaciones, $verificacionId] = DB::transaction(function () use ($nombre, $ruta, $archivo, $comprobacion, $provinciaAlIniciar, $previo, $encolarR2): array {
                $modelo = SolicitudDepositoEloquentModel::query()
                    ->whereKey($this->solicitudId)
                    ->where('investigador_id', (string) auth()->id())
                    ->lockForUpdate()
                    ->firstOrFail();
                abort_unless(in_array($modelo->estado, [EstadoSolicitudDeposito::EnBorrador->value, EstadoSolicitudDeposito::RequiereCorreccion->value], true), 409, 'La solicitud cambió de estado mientras se revisaba el PDF.');
                abort_unless($modelo->provincia_origen === $provinciaAlIniciar, 409, 'La provincia cambió mientras se revisaba el PDF. Vuelve a seleccionarlo.');
                abort_unless($modelo->solicitud_nombre_permiso === $previo->solicitud_nombre_permiso
                    && $modelo->solicitud_proyecto === $previo->solicitud_proyecto, 409, 'El expediente cambió mientras se revisaba el PDF. Vuelve a seleccionarlo.');
                abort_unless(in_array($nombre, $modelo->documentos_requeridos ?? [], true), 409);
                // La nueva ruta invalida la anterior. Su trabajo comprueba vigencia
                // y la cola retira la copia anterior sin bloquear esta petición.
                $documentosActualizados = $modelo->documentos_cargados ?? [];
                $nombresActualizados = $modelo->nombres_archivos_originales ?? [];
                $rutaAnterior = $documentosActualizados[$nombre] ?? null;
                $documentosActualizados[$nombre] = $ruta;
                $nombresActualizados[$nombre] = $archivo->getClientOriginalName();
                $firmas = $modelo->firmas_electronicas ?? [];
                $validaciones = $modelo->validacion_archivos ?? [];
                $firmas[$nombre] = $comprobacion['firma_estado'];
                $validaciones[$nombre] = 'valido';
                $verificacionId = (string) Str::uuid();
                $previas = $modelo->validacion_previa_documentos ?? [];
                $previas[$nombre] = [...$comprobacion, 'ruta' => $ruta,
                    'verificacion_id' => $verificacionId,
                    'firma_verificada' => $comprobacion['firma_estado'] !== 'verificacion_no_disponible',
                    'firma_verificada_en' => now()->toIso8601String(),
                    'comprobado_en' => now()->toIso8601String()];
                $metadatos = $modelo->extraccion_metadatos ?? [];
                $revision = $metadatos['revision_documental'] ?? null;
                $historial = $metadatos['revision_documental_historial'] ?? [];
                if (is_array($revision)) {
                    $historial[] = [...$revision, 'estado' => 'invalidada', 'invalidada_en' => now()->toIso8601String(), 'motivo_invalidacion' => 'El consultor sustituyó documentación del expediente.'];
                }
                $modelo->forceFill([
                    'documentos_cargados' => $documentosActualizados,
                    'nombres_archivos_originales' => $nombresActualizados,
                    'extraccion_estado' => null,
                    'extraccion_metadatos' => [...$metadatos,
                        'wizard_pasos_completados' => $this->pasosCompletados,
                        'revision_documental' => is_array($revision) ? [...$revision, 'estado' => 'invalidada'] : null,
                        'revision_documental_historial' => $historial],
                    'documentos_procesados' => [],
                    'firmas_electronicas' => $firmas,
                    'validacion_archivos' => $validaciones,
                    'validacion_previa_documentos' => $previas,
                ])->save();
                if ($encolarR2) {
                    $idR2 = app(ColaFirmasSolicitudR2::class)
                        ->encolarDocumento($archivo->getRealPath(), $modelo, $nombre, $rutaAnterior);
                    $previas[$nombre]['r2_pendiente_id'] = $idR2;
                    $previas[$nombre]['r2_verificacion_id'] = $verificacionId;
                    $modelo->forceFill(['validacion_previa_documentos' => $previas])->save();
                }

                return [$documentosActualizados, $nombresActualizados, $rutaAnterior, $firmas, $validaciones, $verificacionId];
            });
        } catch (\Throwable $error) {
            if (! $encolarR2) {
                app(AlmacenamientoDepositos::class)->eliminar($ruta);
            }
            report($error);
            $this->reset($propiedad);
            $mensaje = 'No se pudo conservar el documento. Vuelve a seleccionarlo; no se ha aceptado la carga.';
            $this->rechazosDocumentos[$nombre] = ['estado' => 'guardado_no_disponible', 'mensaje' => $mensaje];
            $this->dispatch('documento-rechazado', propiedad: $propiedad, estado: 'guardado_no_disponible', mensaje: $mensaje);
            $this->mostrarToast($mensaje, 'error');

            return;
        }
        $this->documentosCargados = $documentosActualizados;
        $this->nombresArchivosOriginales = $nombresActualizados;
        $this->firmasElectronicas = $firmas;
        $this->validacionArchivos = $validaciones;
        $this->documentosContenidoIncierto = array_values(array_diff($this->documentosContenidoIncierto, [$nombre]));
        if (isset($comprobacion['revision_contenido'])) {
            $this->documentosContenidoIncierto[] = $nombre;
        }
        unset($this->rechazosDocumentos[$nombre]);
        $this->resetErrorBag($propiedad);
        if (! $encolarR2 && is_string($rutaAnterior) && $rutaAnterior !== '') {
            try {
                app(AlmacenamientoDepositos::class)->eliminar($rutaAnterior);
            } catch (\Throwable $error) {
                report($error);
            }
        }
        $this->dispatch('documento-aceptado', propiedad: $propiedad, contenidoIncierto: isset($comprobacion['revision_contenido']));
        $this->dispatch('firma-actualizada', nombre: $nombre, estado: $firmas[$nombre], duracionMs: $comprobacion['firma_duracion_ms']);
        if ($firmas[$nombre] === 'verificacion_no_disponible') {
            $this->mostrarToast('No se pudo comprobar la firma dentro de tres segundos. Puedes volver a comprobarla.', 'warning');
        }

    }

    public function confirmarCargaContenidoIncierto(): void
    {
        $pendiente = $this->confirmacionContenidoPendiente;
        abort_unless(is_array($pendiente) && ($pendiente['solicitud_id'] ?? null) === $this->solicitudId
            && (int) ($pendiente['creada_en'] ?? 0) >= time() - 600, 409, 'La confirmación caducó. Selecciona nuevamente el PDF.');
        $propiedad = $this->propiedadParaDocumento($pendiente['nombre']);
        $archivo = $this->{$propiedad};
        abort_unless($propiedad === $pendiente['propiedad'] && $archivo instanceof TemporaryUploadedFile
            && $archivo->getFilename() === $pendiente['archivo_temporal']
            && hash_equals((string) $pendiente['sha256'], (string) hash_file('sha256', $archivo->getRealPath())),
            409, 'El archivo cambió. Selecciona nuevamente el PDF.');
        $this->confirmacionContenidoPendiente = null;
        $this->modal('confirmar-contenido-incierto')->close();
        $this->registrarDocumentoCargado($propiedad, $pendiente['nombre'], $archivo, confirmarContenidoIncierto: true);
    }

    public function cancelarCargaContenidoIncierto(): void
    {
        if ($this->confirmacionContenidoPendiente !== null) {
            $this->reset($this->propiedadParaDocumento($this->confirmacionContenidoPendiente['nombre']));
        }
        $this->confirmacionContenidoPendiente = null;
        $this->modal('confirmar-contenido-incierto')->close();
    }

    /**
     * Elimina un documento previamente cargado.
     */
    public function eliminarDocumento(string $nombre): void
    {
        $this->pasosCompletados = array_values(array_filter($this->pasosCompletados, fn ($p) => $p < 3));
        if (isset($this->documentosCargados[$nombre])) {
            $rutas = $this->persistirRetiroDocumento($nombre);

            // Primero se hace durable la nueva versión del expediente y se invalida
            // cualquier decisión humana asociada. Solo después se retira el objeto;
            // así una caída de almacenamiento nunca deja a la base apuntando a una
            // revisión de archivos que ya no representa el expediente.
            foreach ($rutas as $ruta) {
                try {
                    app(AlmacenamientoDepositos::class)->eliminar($ruta);
                } catch (\Throwable $error) {
                    if (! DB::table(ColaFirmasSolicitudR2::TABLA)
                        ->where('solicitud_id', $this->solicitudId)->where('ruta', $ruta)->where('estado', 'cancelado')->exists()) {
                        throw $error;
                    }
                    report($error);
                    $this->mostrarToast('El documento se retiró del expediente. Su eliminación del almacenamiento se volverá a intentar.', 'warning');
                }
            }
        }

        $this->estadoValidacionContenido = '';
        $this->erroresDocumentales = [];
        $this->advertenciasDocumentales = [];

        $this->analisisDocumentalCompletado = false;

        $this->documentosContenidoIncierto = array_values(array_diff($this->documentosContenidoIncierto, [$nombre]));

        $propiedad = $this->propiedadParaDocumento($nombre);
        $this->reset($propiedad);

        $this->persistirEstadoWizard();
        $this->dispatch('documento-eliminado', nombre: $nombre);
    }

    public function sugerirPreguntaAsistencia(string $tema): void
    {
        $preguntas = [
            'requeridos' => '¿Qué documentos debo adjuntar en este paso?',
            'justificacion' => '¿Qué debe incluir la carta de justificación?',
            'firmas' => 'Ya firmé mi solicitud, ¿qué pasa con las firmas de los otros PDF?',
            'formato' => '¿Qué formato y tamaño de archivo se acepta?',
            'autorizacion' => '¿Qué autorización debo subir?',
            'movilizacion' => '¿Qué guía de movilización debo subir?',
            'expediente' => '¿Cómo sé si un PDF corresponde a su casilla?',
            'ausencia' => 'No tengo documentos',
        ];

        if (! isset($preguntas[$tema])) {
            return;
        }

        $this->preguntaAsistencia = $preguntas[$tema];
        $this->enviarPreguntaAsistencia();
    }

    public function enviarPreguntaAsistencia(): void
    {
        if ($this->paso !== 3) {
            return;
        }

        $pregunta = trim($this->preguntaAsistencia);
        if ($pregunta === '' || mb_strlen($pregunta) > 240) {
            $this->addError('preguntaAsistencia', 'Escribe una pregunta de hasta 240 caracteres.');
            $this->dispatch('show-toast', message: 'Escribe una pregunta de hasta 240 caracteres.', variant: 'warning');

            return;
        }

        $this->resetErrorBag('preguntaAsistencia');
        $this->preguntaAsistencia = '';
        $historial = array_slice($this->mensajesAsistencia, -6);
        $this->mensajesAsistencia[] = ['rol' => 'usuario', 'texto' => $pregunta];

        $limite = 'asistencia-documental:'.auth()->id();
        if (RateLimiter::tooManyAttempts($limite, 12)) {
            $respuesta = 'Has enviado varias preguntas seguidas. Espera un minuto para continuar.';
        } else {
            RateLimiter::hit($limite, 60);
            $respuesta = app(AsistenteDocumentalDepositos::class)->responder($pregunta, $this->documentosRequeridos, $historial, [
                'cargados' => array_keys($this->documentosCargados),
                'rechazos' => $this->rechazosDocumentos,
                'solicitud_firmada' => $this->solicitudFirmada,
            ]);
        }

        $this->mensajesAsistencia[] = ['rol' => 'bot', 'texto' => $respuesta];
        $this->mensajesAsistencia = array_slice($this->mensajesAsistencia, -20);
        $this->dispatch('asistencia-mensaje-enviado');
    }

    /** Solicita que curaduría resuelva incertidumbres, sin declarar documentos ausentes. */
    public function solicitarRevisionDocumental(SolicitarRevisionDocumentalHandler $handler): void
    {
        if ($this->solicitudId === null || $this->documentosCargados === []) {
            return;
        }

        ($handler)(new SolicitarRevisionDocumentalInput(
            $this->solicitudId,
            $this->datosRevisionDocumental('incertidumbre documental detectada por el analizador'),
        ));
        $this->intervencionCuratoriaActiva = true;
    }

    /**
     * Verifica y avanza en el paso 3.
     */
    public function guardarPasoTres(): void
    {
        $this->actualizarFirmas();
        if ($this->rechazosDocumentos !== []) {
            $this->addError('documentos', 'Reemplaza los documentos rechazados antes de continuar.');
            $this->mostrarToast('Reemplaza los documentos rechazados antes de continuar.', 'warning');

            return;
        }
        $actual = SolicitudDepositoEloquentModel::query()->whereKey($this->solicitudId)
            ->where('investigador_id', (string) auth()->id())->firstOrFail();
        foreach ($this->documentosRequeridos as $doc) {
            if (! isset($this->documentosCargados[$doc])) {
                $this->addError('documentos', "El documento \"{$doc}\" es requerido.");
                $this->mostrarToast("El documento \"{$doc}\" es requerido.", 'warning');

                return;
            }
            $previa = $actual->validacion_previa_documentos[$doc] ?? [];
            if (($previa['ruta'] ?? null) !== ($actual->documentos_cargados[$doc] ?? null)
                || ($previa['firma_verificada'] ?? false) !== true) {
                $this->addError('documentos', 'Cada PDF debe completar su propia comprobación de contenido y firma.');
                $this->mostrarToast('Cada PDF debe completar su propia comprobación de contenido y firma.', 'warning');

                return;
            }
        }

        foreach ($this->documentosRequeridos as $doc) {
            if (($this->validacionArchivos[$doc] ?? null) !== 'valido') {
                $this->mostrarToast('Espera la revisión del contenido y corrige los archivos señalados.', 'error');

                return;
            }
            if (! in_array($this->firmasElectronicas[$doc] ?? '', ['firmado', 'firmado_sin_revocacion'], true)) {
                $this->mostrarToast('Espera la comprobación de firmas y corrige los documentos indicados antes de continuar.', 'error');

                return;
            }
        }

        if ($this->analisisDocumentalCompletado) {
            $sinVerificar = array_filter(array_intersect_key($this->firmasElectronicas, array_flip($this->documentosRequeridos)), fn ($estado) => ! in_array($estado, ['firmado', 'firmado_sin_revocacion'], true));
            if ($sinVerificar !== []) {
                $this->mostrarToast('Adjunta documentos firmados y corrige las firmas inválidas antes de continuar.', 'error');

                return;
            }
            $this->pasosCompletados = array_values(array_unique([...$this->pasosCompletados, 3]));
            $this->paso = 4;
            $this->persistirEstadoWizard();
            $this->avisarDatosPendientes();

            return;
        }

        if (! $this->extraccionProcesando && $this->solicitudId !== null) {
            $this->resetErrorBag('documentos');
            $this->estadoValidacionContenido = '';
            $this->erroresDocumentales = [];
            $this->advertenciasDocumentales = [];
            $this->advertenciaExtraccion = '';

            $versionDocumental = ExtraccionDatosDocumentoJob::huellaDocumental($this->documentosCargados);
            $ejecucionId = (string) Str::uuid();
            $modelo = SolicitudDepositoEloquentModel::query()
                ->whereKey($this->solicitudId)
                ->where('investigador_id', (string) auth()->id())
                ->firstOrFail();
            $metadatos = $modelo->extraccion_metadatos ?? [];
            unset($metadatos['fallo_extraccion']);
            $metadatos['ejecucion_id'] = $ejecucionId;
            $modelo->forceFill([
                'extraccion_estado' => 'en_cola',
                'documentos_procesados' => [],
                'extraccion_metadatos' => $metadatos,
            ])->save();

            try {
                ExtraccionDatosDocumentoJob::dispatch(
                    $this->solicitudId,
                    array_intersect_key($this->documentosCargados, array_flip($this->documentosRequeridos)),
                    $versionDocumental,
                    $ejecucionId,
                );
            } catch (\Throwable $error) {
                Log::error('No fue posible encolar la extracción documental', [
                    'solicitudId' => $this->solicitudId,
                    'error' => $error->getMessage(),
                ]);
                $mensaje = 'El análisis no pudo ponerse en cola. Conservamos tus archivos; vuelve a intentarlo en unos minutos.';
                $metadatos['fallo_extraccion'] = [
                    'codigo' => 'cola_no_disponible',
                    'documento' => null,
                    'mensaje_usuario' => $mensaje,
                    'reintento_permitido' => true,
                    'ocurrido_en' => now()->toIso8601String(),
                    'version_documental' => $versionDocumental,
                ];
                $modelo->forceFill([
                    'extraccion_estado' => 'fallida',
                    'extraccion_metadatos' => $metadatos,
                ])->save();
                $this->advertenciaExtraccion = 'error_cola';
                $this->metadatosExtraccion = $metadatos;
                $this->avanzarDesdeFalloExtraccion($mensaje, 'error_cola');

                return;
            }
            $this->extraccionProcesando = true;
            $this->extraccionIniciadaEn = now()->timestamp;
            // Persiste el estado para que updated_at refleje el momento del dispatch,
            // no el de la última subida de documento. Así el timeout de verificarExtraccion()
            // se mide desde el instante correcto tras una recarga de página.
            $this->persistirEstadoWizard();
        }
    }

    public function repetirVerificacionFirmas(): void
    {
        if ($this->paso !== 3 || $this->extraccionProcesando || $this->documentosCargados === []) {
            return;
        }
        $pendientes = DB::transaction(function (): array {
            $modelo = SolicitudDepositoEloquentModel::query()->whereKey($this->solicitudId)
                ->where('investigador_id', (string) auth()->id())->lockForUpdate()->firstOrFail();
            $firmas = $modelo->firmas_electronicas ?? [];
            $pendientes = [];
            foreach (($modelo->documentos_cargados ?? []) as $nombre => $ruta) {
                if (($modelo->validacion_archivos[$nombre] ?? null) !== 'valido'
                    || ($firmas[$nombre] ?? null) === 'firmado') {
                    continue;
                }
                $previas = $modelo->validacion_previa_documentos ?? [];
                if (($previas[$nombre]['ruta'] ?? null) !== $ruta) {
                    continue;
                }
                $fecha = $previas[$nombre]['comprobado_en'] ?? null;
                if (($firmas[$nombre] ?? null) === 'validando' && is_string($fecha)
                    && Carbon::parse($fecha)->diffInSeconds(now(), true) < 180) {
                    continue;
                }
                $token = (string) Str::uuid();
                $previas[$nombre]['verificacion_id'] = $token;
                $previas[$nombre]['firma_verificada'] = false;
                $previas[$nombre]['comprobado_en'] = now()->toIso8601String();
                $modelo->validacion_previa_documentos = $previas;
                $firmas[$nombre] = 'validando';
                $pendientes[$nombre] = ['ruta' => $ruta, 'token' => $token];
            }
            $modelo->forceFill(['firmas_electronicas' => $firmas])->save();
            $this->firmasElectronicas = $firmas;

            return $pendientes;
        });
        foreach ($pendientes as $nombre => $pendiente) {
            $this->dispatch('firma-actualizada', nombre: $nombre, estado: 'validando');
            try {
                VerificarFirmaDocumentoJob::dispatchSync($this->solicitudId, $nombre, $pendiente['ruta'], $pendiente['token']);
            } catch (\Throwable $error) {
                report($error);
                (new VerificarFirmaDocumentoJob($this->solicitudId, $nombre, $pendiente['ruta'], $pendiente['token']))->failed($error);
            }
        }
        $this->actualizarFirmas();
    }

    public function actualizarFirmas(): void
    {
        if ($this->paso !== 3 || $this->solicitudId === null) {
            return;
        }
        $this->prepararRevisionesHistoricas();
        $modelo = SolicitudDepositoEloquentModel::query()->whereKey($this->solicitudId)->where('investigador_id', (string) auth()->id())->first();
        if ($modelo === null) {
            return;
        }
        $this->documentosCargados = $modelo->documentos_cargados ?? [];
        $this->nombresArchivosOriginales = $modelo->nombres_archivos_originales ?? [];
        $this->analisisDocumentalCompletado = $modelo->extraccion_estado === 'completada';
        $nuevasFirmas = $modelo->firmas_electronicas ?? [];
        $nuevasValidaciones = $modelo->validacion_archivos ?? [];
        foreach ($nuevasValidaciones as $nombre => $estado) {
            $mensaje = $modelo->validacion_previa_documentos[$nombre]['mensaje']
                ?? ($estado === 'revision_fallida' ? 'No se pudo leer y confirmar el tipo del PDF. Elimina el archivo y vuelve a cargarlo.'
                    : 'El PDF no supera la comprobación de contenido.');
            if (($this->validacionArchivos[$nombre] ?? null) !== $estado) {
                $this->dispatch('archivo-validado', nombre: $nombre, estado: $estado, mensaje: $mensaje);
                if ($estado === 'valido') {
                    unset($this->rechazosDocumentos[$nombre]);
                }
            }
            if (! in_array($estado, ['valido', 'analizando'], true)) {
                $this->rechazosDocumentos[$nombre] = ['estado' => $estado, 'mensaje' => $mensaje];
            }
        }
        $this->validacionArchivos = $nuevasValidaciones;
        foreach ($nuevasFirmas as $nombre => $estado) {
            if (($this->firmasElectronicas[$nombre] ?? null) !== $estado) {
                $this->dispatch('firma-actualizada', nombre: $nombre, estado: $estado);
            }
        }
        $this->firmasElectronicas = $nuevasFirmas;
    }

    private function prepararRevisionesHistoricas(): void
    {
        $pendientes = DB::transaction(function (): array {
            $modelo = SolicitudDepositoEloquentModel::query()->whereKey($this->solicitudId)
                ->where('investigador_id', (string) auth()->id())->lockForUpdate()->first();
            if ($modelo === null) {
                return [];
            }
            $previas = $modelo->validacion_previa_documentos ?? [];
            $estados = $modelo->validacion_archivos ?? [];
            $firmas = $modelo->firmas_electronicas ?? [];
            $pendientes = [];
            foreach (($modelo->documentos_cargados ?? []) as $nombre => $ruta) {
                if (! in_array($nombre, $modelo->documentos_requeridos ?? [], true)
                    || ($previas[$nombre]['ruta'] ?? null) === $ruta) {
                    continue;
                }
                $previas[$nombre] = ['ruta' => $ruta, 'firma_verificada' => false];
                $estados[$nombre] = 'analizando';
                unset($firmas[$nombre]);
                $pendientes[$nombre] = $ruta;
            }
            if ($pendientes !== []) {
                $metadata = $modelo->extraccion_metadatos ?? [];
                unset($metadata['ejecucion_id'], $metadata['confirmacion_humana']);
                $modelo->forceFill(['validacion_previa_documentos' => $previas,
                    'validacion_archivos' => $estados, 'firmas_electronicas' => $firmas,
                    'extraccion_estado' => 'pendiente', 'extraccion_metadatos' => $metadata])->save();
                $this->extraccionProcesando = false;
            }

            return $pendientes;
        });
        foreach ($pendientes as $nombre => $ruta) {
            try {
                ClasificarDocumentoCargadoJob::dispatch($this->solicitudId, $nombre, $ruta);
            } catch (\Throwable $error) {
                (new ClasificarDocumentoCargadoJob($this->solicitudId, $nombre, $ruta))->failed($error);
            }
        }
    }

    /**
     * Verifica el estado de la extracción asíncrona.
     */
    public function verificarExtraccion(
        ValidarDocumentacionInicialHandler $validar,
    ): void {
        if (! $this->extraccionProcesando || $this->solicitudId === null) {
            return;
        }

        $model = SolicitudDepositoEloquentModel::query()
            ->whereKey($this->solicitudId)
            ->where('investigador_id', (string) auth()->id())
            ->first();

        if ($model === null) {
            return;
        }

        $this->documentosProcesados = $model->documentos_procesados ?? [];

        $this->intervaloExtraccion = $model->extraccion_estado === 'procesando' ? 2 : 5;

        $segundosTranscurridos = $this->extraccionIniciadaEn > 0
            ? now()->timestamp - $this->extraccionIniciadaEn
            : 0;

        // Queue nunca arrancó el job (estado sigue null tras 45 s).
        if (in_array($model->extraccion_estado, [null, 'en_cola'], true) && $segundosTranscurridos > 45) {
            $this->extraccionProcesando = false;
            $this->advertenciaExtraccion = 'error_cola';
            $this->avanzarDesdeFalloExtraccion(
                'El análisis todavía no pudo iniciar. Conservamos tus archivos; vuelve a intentarlo en unos minutos.',
                'error_cola',
            );

            return;
        }

        // Job arrancó pero el worker murió a mitad (estado 'procesando' por más de 5 min).
        if ($model->extraccion_estado === 'procesando' && $segundosTranscurridos > 300) {
            $this->extraccionProcesando = false;
            $this->advertenciaExtraccion = 'error_cola';
            $this->avanzarDesdeFalloExtraccion(
                'El análisis excedió el tiempo disponible. Conservamos tus archivos; vuelve a intentarlo.',
                'error_cola',
            );

            return;
        }

        if ($model->extraccion_estado === 'error_modelo') {
            $this->extraccionProcesando = false;
            $this->advertenciaExtraccion = 'error_modelo';
            $this->metadatosExtraccion = $model->extraccion_metadatos ?? [];
            $this->avanzarDesdeFalloExtraccion(
                $this->mensajeFalloExtraccion('El motor local de lectura no está disponible temporalmente. Conservamos tus archivos; vuelve a intentar el análisis.'),
                'error_modelo',
            );

            return;
        }

        if ($model->extraccion_estado === 'fallida') {
            $this->extraccionProcesando = false;
            $this->advertenciaExtraccion = 'error_procesamiento';
            $this->metadatosExtraccion = $model->extraccion_metadatos ?? [];
            $this->avanzarDesdeFalloExtraccion(
                $this->mensajeFalloExtraccion('El análisis se interrumpió. Conservamos tus archivos; vuelve a intentar.'),
                'error_procesamiento',
            );

            return;
        }

        if ($model->extraccion_estado === 'completada') {
            $this->extraccionProcesando = false;

            $this->metadatosExtraccion = $model->extraccion_metadatos ?? [];
            $this->aplicarResultadosDocumentales($this->metadatosExtraccion);
            if ($this->estadoValidacionContenido === 'rechazado' && ! $this->revisionPreviaFavorableVigente()) {
                $this->addError(
                    'documentos',
                    'Corrige el contenido de los documentos indicados para continuar.',
                );

                return;
            }

            $outputValidar = ($validar)(new ValidarDocumentacionInicialInput(
                solicitudId: $this->solicitudId,
                provinciaOrigen: $this->provincia ?: null,
                documentosAdjuntos: $this->documentosCargados,
            ));
            $this->estadoDocumental = $outputValidar->estadoDocumental->value;

            $this->datosExtraidos = $this->construirDatosExtraidos($model);
            $this->datosFaltantes = $this->faltantesDeDatos($model);
            $this->datosIngresadosManualmente = $model->datos_ingresados_manualmente ?? [];

            // Eliminar faltantes obsoletos que ya no pertenecen al flujo actual.
            $this->datosFaltantes = array_values(
                array_filter($this->datosFaltantes, fn ($campo) => array_key_exists($campo, $this->datosExtraidos))
            );

            $this->firmasElectronicas = $model->firmas_electronicas ?? [];
            $this->analisisDocumentalCompletado = true;
            $this->pasosCompletados = array_values(array_unique([...$this->pasosCompletados, 3]));
            $this->paso = 4;
            $this->persistirEstadoWizard();
            $this->avisarDatosPendientes();
        }
    }

    /**
     * Avanza al paso 4 cuando la extracción falló, dejando todos los campos
     * vacíos para que el usuario los complete manualmente.
     */
    private function avanzarDesdeFalloExtraccion(
        ?string $mensaje = null,
        string $estado = 'error_procesamiento',
    ): void {
        $regulatorios = [
            'Copia de la autorización de recolección (MAE)',
            'Copia del permiso de movilización',
        ];
        if (array_intersect($regulatorios, $this->documentosRequeridos) !== []) {
            $this->estadoValidacionContenido = $estado;
            $this->erroresDocumentales = [
                $mensaje ?? 'No fue posible procesar los documentos regulatorios. Conservamos tus archivos; vuelve a intentar.',
            ];
            $this->addError('documentos', $this->erroresDocumentales[0]);

            return;
        }

        if ($this->tipoTramite === TipoTramite::Deposito->value) {
            $grupo = trim($this->solicitudGrupo);
            if ($this->origenRecoleccion === 'Exterior (Extranjero)') {
                $this->datosExtraidos = [
                    'N.º Investigación' => null,
                    'Grupo Animal' => $grupo !== '' ? $grupo : null,
                    'Administración Política' => null,
                    'Localidad' => null,
                    'N.º Individuos' => null,
                ];
            } else {
                $this->datosExtraidos = [
                    'N.º Permiso Recolección' => null,
                    'N.º Permiso Movilización' => null,
                    'Grupo Animal' => $grupo !== '' ? $grupo : null,
                    'Provincia' => null,
                    'Localidad' => null,
                    'N.º Individuos' => null,
                    'N.º Morfoespecies' => null,
                    'N.º Lotes' => null,
                ];
            }
            if (ReglaDocumentacionRequerida::sinPermisosNacionales(
                $this->tipoTramite, $this->origenRecoleccion, $this->situacionRegulatoria,
            )) {
                unset($this->datosExtraidos['N.º Permiso Recolección'], $this->datosExtraidos['N.º Permiso Movilización']);
            }
            $this->datosFaltantes = array_values(array_diff(
                array_keys($this->datosExtraidos),
                $grupo !== '' ? ['Localidad', 'Grupo Animal'] : ['Localidad'],
            ));
        } else {
            $this->datosExtraidos = [
                'Grupo Animal' => null,
                'Origen Donación' => null,
                'N.º Individuos' => null,
                'N.º Morfoespecies' => null,
                'N.º Lotes' => null,
            ];
            $this->datosFaltantes = ['N.º Individuos', 'N.º Morfoespecies', 'N.º Lotes'];
        }

        $this->pasosCompletados = array_values(array_unique([...$this->pasosCompletados, 3]));
        $this->paso = 4;
        $this->persistirEstadoWizard();
        $this->avisarDatosPendientes();
    }

    private function avisarDatosPendientes(): void
    {
        if ($this->datosFaltantes !== []) {
            $this->mostrarToast('Completa los datos pendientes: '.implode(', ', $this->datosFaltantes).'.', 'error');
        }
    }

    private function mensajeFalloExtraccion(string $predeterminado): string
    {
        $fallo = $this->metadatosExtraccion['fallo_extraccion'] ?? null;
        $mensaje = is_array($fallo) ? ($fallo['mensaje_usuario'] ?? null) : null;

        return is_string($mensaje) && trim($mensaje) !== ''
            ? trim($mensaje)
            : $predeterminado;
    }

    // ── Paso 5 – Datos ─────────────────────────────────────────────────────────────

    public function iniciarEdicionDato(string $campo): void
    {
        $this->datosEnEdicion[$this->claveSegura($campo)] = $this->datosExtraidos[$campo] ?? '';
    }

    public function abrirEditorManual(string $campo): void
    {
        if ($campo === 'Grupo Animal' && $this->tipoTramite === TipoTramite::Deposito->value && filled($this->solicitudGrupo)) {
            return;
        }

        if (! in_array($campo, ['Cargo', 'Institución'], true) && ! array_key_exists($campo, $this->datosExtraidos)) {
            return;
        }

        $erroresEditor = ['valorEditorManual', 'localidadEspecifica', 'datosEnEdicion.'.$this->claveSegura($campo)];
        if ($this->campoEditorManual !== '') {
            $erroresEditor[] = 'datosEnEdicion.'.$this->claveSegura($this->campoEditorManual);
        }
        $this->resetValidation($erroresEditor);
        $this->campoEditorManual = $campo;
        $this->localidadEspecifica = '';
        $this->valorEditorManual = match ($campo) {
            'Cargo' => $this->cargoConsultor,
            'Institución' => $this->institucionConsultor,
            default => (string) ($this->datosExtraidos[$campo] ?? ''),
        };
        if ($campo === 'Cargo') {
            $cargoActual = mb_strtolower($this->valorEditorManual);
            $this->valorEditorManual = (string) (DB::table('usuarios.cargos_catalogo')->where('activo', true)
                ->pluck('nombre')->first(fn ($nombre) => mb_strtolower($nombre) === $cargoActual)
                ?? $this->valorEditorManual);
        }
        $this->modal('editar-dato-deposito')->show();
    }

    public function guardarEditorManual(CompletarDatosManualesHandler $handler): void
    {
        $campo = $this->campoEditorManual;
        if (! in_array($campo, ['Cargo', 'Institución'], true) && ! array_key_exists($campo, $this->datosExtraidos)) {
            return;
        }

        $valor = trim($this->valorEditorManual);
        $this->resetValidation(['valorEditorManual', 'localidadEspecifica']);
        $limite = $campo === 'Localidad' ? CatalogoLocalidadesDeposito::MAXIMO_CARACTERES : ($campo === 'Cargo' ? 120 : ($campo === 'Institución' ? 160 : 255));
        if (($valor === '' && $campo !== 'Localidad') || mb_strlen($valor) > $limite) {
            $this->addError('valorEditorManual', "Ingresa un valor de hasta {$limite} caracteres.");

            return;
        }

        if ($campo === 'Cargo' && ! DB::table('usuarios.cargos_catalogo')
            ->where('nombre', $valor)->where('activo', true)->exists()) {
            $this->addError('valorEditorManual', 'Selecciona un cargo de la lista.');

            return;
        }

        if ($campo === 'Institución' && ! DB::table('usuarios.instituciones_catalogo')
            ->where('nombre', $valor)->where('activo', true)->exists()) {
            $this->addError('valorEditorManual', 'Selecciona una institución de la lista.');

            return;
        }

        if ($campo === 'Provincia' && $this->provincia !== '' && $valor !== $this->provincia) {
            $this->addError('valorEditorManual', "Selecciona {$this->provincia}, la provincia indicada en la zona de recolección.");

            return;
        }

        if ($campo === 'Localidad' && $valor !== '' && $valor !== ($this->datosExtraidos['Localidad'] ?? '')
            && ! CatalogoLocalidadesDeposito::contiene($this->provincia, $valor)) {
            $this->addError('valorEditorManual', 'Selecciona una localidad de la provincia de recolección.');

            return;
        }

        if ($campo === 'Cargo' || $campo === 'Institución') {
            $atributo = $campo === 'Cargo' ? 'cargo' : 'institucion';
            auth()->user()->update([$atributo => $valor]);
            if ($campo === 'Cargo') {
                $this->cargoConsultor = $valor;
            } else {
                $this->institucionConsultor = $valor;
            }
        } else {
            $clave = $this->claveSegura($campo);
            $this->datosEnEdicion[$clave] = $valor;
            $this->guardarDatoFaltante($campo, $handler);
            if ($this->getErrorBag()->has("datosEnEdicion.{$clave}")) {
                $this->addError('valorEditorManual', $this->getErrorBag()->first("datosEnEdicion.{$clave}"));

                return;
            }
        }

        $this->campoEditorManual = '';
        $this->valorEditorManual = '';
        $this->localidadEspecifica = '';
        $this->modal('editar-dato-deposito')->close();
        if ($this->datosFaltantes === [] && trim($this->cargoConsultor) !== '' && trim($this->institucionConsultor) !== '') {
            $this->mostrarToast('Datos completos. Puedes continuar.', 'success');
        }
    }

    /**
     * Cancela la edición de un dato faltante.
     *
     * @param  string  $campo  El nombre del campo.
     */
    public function cancelarEdicionDato(string $campo): void
    {
        unset($this->datosEnEdicion[$this->claveSegura($campo)]);
    }

    public function guardarDatoFaltante(string $campo, CompletarDatosManualesHandler $handler): void
    {
        $clave = $this->claveSegura($campo);
        $valor = $this->datosEnEdicion[$clave] ?? '';
        $this->resetValidation(['datosEnEdicion.'.$clave]);

        if ($campo === 'Grupo Animal' && $this->tipoTramite === TipoTramite::Deposito->value && filled($this->solicitudGrupo)) {
            $this->addError("datosEnEdicion.{$clave}", 'El grupo procede de la solicitud firmada.');

            return;
        }

        if (trim((string) $valor) === '' && $campo !== 'Localidad') {
            $this->addError("datosEnEdicion.{$clave}", 'El valor no puede estar vacío.');

            return;
        }

        if ($campo === 'Provincia' && ! in_array($valor, array_column(CatalogoTerritorialEcuador::provincias(), 'nombre'), true)) {
            $this->addError("datosEnEdicion.{$clave}", 'Selecciona una provincia del catálogo.');

            return;
        }

        $camposCuantitativos = ['N.º Individuos', 'N.º Morfoespecies', 'N.º Lotes'];
        if (in_array($campo, $camposCuantitativos, true)
            && ! ReglaCantidadesMaterial::esValida((string) $valor)) {
            $this->addError("datosEnEdicion.{$clave}", 'Ingresa un número mayor que cero');

            return;
        }

        $output = ($handler)(new CompletarDatosManualesInput(
            solicitudId: $this->solicitudId,
            campo: $campo,
            valor: $valor,
        ));

        $this->datosExtraidos[$campo] = $valor;
        if ($campo === 'Localidad') {
            $this->localidad = (string) $valor;
            $this->localidadOrigenCodigo = '';
        }
        $this->datosFaltantes = array_values(
            array_filter($this->datosFaltantes, fn (string $c) => $c !== $campo)
        );
        if (! in_array($campo, $this->datosIngresadosManualmente, true)) {
            $this->datosIngresadosManualmente[] = $campo;
        }
        unset($this->datosEnEdicion[$clave]);
        $this->invalidarConfirmacionExtraccion();
    }

    public function guardarPasoCuatro(): void
    {
        $this->datosFaltantes = array_values(array_diff($this->datosFaltantes, ['Localidad']));
        foreach ($this->documentosRequeridos as $documento) {
            if (isset($this->documentosCargados[$documento])
                && (($this->validacionArchivos[$documento] ?? '') !== 'valido'
                    || ! in_array($this->firmasElectronicas[$documento] ?? '', ['firmado', 'firmado_sin_revocacion'], true))) {
                $this->mostrarToast('La firma de '.$documento.' debe verificarse antes de continuar.', 'error');

                return;
            }
        }
        $usuario = auth()->user();
        $cargo = trim($this->cargoConsultor);
        $institucion = trim($this->institucionConsultor);
        if ($cargo === '' || $institucion === '' || mb_strlen($cargo) > 120 || mb_strlen($institucion) > 160) {
            $this->mostrarToast('Ingresa un cargo y una institución válidos antes de continuar.', 'error');

            return;
        }

        if (! DB::table('usuarios.instituciones_catalogo')->where('nombre', $institucion)->where('activo', true)->exists()) {
            $this->mostrarToast('Selecciona una institución disponible en la lista.', 'error');

            return;
        }

        $usuario->update(['cargo' => $cargo, 'institucion' => $institucion]);

        if (! empty($this->datosFaltantes)) {
            $this->avisarDatosPendientes();

            return;
        }

        $modeloCantidades = SolicitudDepositoEloquentModel::query()->whereKey($this->solicitudId)
            ->where('investigador_id', (string) auth()->id())->firstOrFail();
        $cantidadesRequeridas = ['N.º Individuos' => 'nro_individuos'];
        if ($modeloCantidades->origen_recoleccion !== 'Exterior (Extranjero)') {
            $cantidadesRequeridas += ['N.º Morfoespecies' => 'nro_morfoespecies', 'N.º Lotes' => 'nro_lotes'];
        }
        foreach ($cantidadesRequeridas as $campoCantidad => $columnaCantidad) {
            if (! ReglaCantidadesMaterial::esValida($modeloCantidades->{$columnaCantidad} === null ? null : (string) $modeloCantidades->{$columnaCantidad})) {
                $this->datosFaltantes = array_values(array_unique([...$this->datosFaltantes, $campoCantidad]));
                $this->mostrarToast("{$campoCantidad} debe ser un número entero mayor que cero.", 'warning');

                return;
            }
        }

        if ($this->origenRecoleccion === 'Nacional (Ecuador)') {
            $provinciaDato = trim((string) ($this->datosExtraidos['Provincia'] ?? ''));
            if ($provinciaDato !== '' && $provinciaDato !== $this->provincia) {
                $this->mostrarToast('La provincia del material debe coincidir con la zona de recolección.', 'error');

                return;
            }

        }

        // Validar que cada número de permiso ingresado tenga su documento de respaldo
        $permisosConDocumento = [
            'N.º Permiso Recolección' => 'Copia de la autorización de recolección (MAE)',
            'N.º Permiso Movilización' => 'Copia del permiso de movilización',
        ];

        foreach ($permisosConDocumento as $campo => $documento) {
            $tieneNumero = ! empty($this->datosExtraidos[$campo] ?? null);
            $tieneDocumento = isset($this->documentosCargados[$documento]);

            if ($tieneNumero && ! $tieneDocumento) {
                $this->mostrarToast(
                    "Ingresaste el {$campo} pero no adjuntaste el documento «{$documento}». Regresa al paso anterior y cárgalo.",
                    'error'
                );

                return;
            }
        }

        $this->prepararRegistroNativoDesdeExpediente();
        $this->registrarConfirmacionExtraccion();
        $this->pasosCompletados = array_values(array_unique([...$this->pasosCompletados, 4]));
        $this->paso = 7;
        $this->persistirEstadoWizard();
        $this->dispatch('close-toast');
    }

    public function volverADocumentos(): void
    {
        $this->paso = 3;
        $this->analisisDocumentalCompletado = false;
        $this->firmasElectronicas = [];
        $this->persistirEstadoWizard();
    }

    private function prepararRegistroNativoDesdeExpediente(): void
    {
        if ($this->fuenteMatriz === 'excel') {
            return;
        }
        // Un detalle ya guardado se revisa con sus valores, incluso al retroceder.
        if ($this->matrizCargada && count($this->registrosNativos) === 1
            && $this->registroNativo['scientificName'] !== '') {
            return;
        }

        $this->registroNativo = array_replace($this->registroNativo, [
            'identifiedBy' => auth()->user()->name,
            'recordedBy' => auth()->user()->name,
            'dateIdentified' => now(FechaEcuador::ZONA)->toDateString(),
            'individualCount' => (int) ($this->datosExtraidos['N.º Individuos'] ?? 1),
            'verbatimLocality' => (string) ($this->datosExtraidos['Localidad'] ?? $this->localidad),
            'researchPermit' => (string) ($this->datosExtraidos['N.º Permiso Recolección'] ?? 'No aplica — expediente justificado'),
            'transportPermit' => (string) ($this->datosExtraidos['N.º Permiso Movilización'] ?? 'No aplica — expediente justificado'),
            'recordNumber' => (string) ($this->muestrasDetectadas[0]['recordNumber'] ?? $this->numeroSolicitud.'-001'),
            'stateProvince' => (string) ($this->datosExtraidos['Provincia'] ?? ''),
        ]);
    }

    // ── Paso 6 – Detalle y matriz de especies ──────────────────────────────────────

    public function descargarPlantillaMatriz(): StreamedResponse
    {
        abort_unless(SolicitudDepositoEloquentModel::query()->whereKey($this->solicitudId)
            ->where('investigador_id', (string) auth()->id())->exists(), 403);

        return app(PlantillaMatrizDepositante::class)->descargar();
    }

    public function updatedArchivoMatriz(): void
    {
        if ($this->archivoMatriz === null) {
            return;
        }
        $expediente = SolicitudDepositoEloquentModel::query()->whereKey($this->solicitudId)
            ->where('investigador_id', (string) auth()->id())
            ->whereIn('estado', [EstadoSolicitudDeposito::EnBorrador->value, EstadoSolicitudDeposito::RequiereCorreccion->value])->first();
        abort_unless($expediente, 403);

        try {
            $this->validate(
                ['archivoMatriz' => 'file|mimes:xlsx|max:10240'],
                [
                    'archivoMatriz.mimes' => 'Solo se admiten archivos .xlsx',
                    'archivoMatriz.max' => 'El archivo no debe superar los 10 MB.',
                ]
            );
        } catch (ValidationException $error) {
            $this->rechazarMatriz($error->validator->errors()->first());
            $this->resetErrorBag('archivoMatriz');

            return;
        }

        $this->errorMatriz = '';
        $this->camposObligatoriosVacios = [];

        // El caso de uso valida antes de sustituir el agregado en transacción.
        // Nunca borrar la matriz anterior por seleccionar otro archivo.
        try {
            $parseado = app(LectorMatrizDeposito::class)->leer($this->archivoMatriz->getRealPath(), [
                'researchPermit' => (string) ($expediente->nro_permiso_recoleccion ?: 'No aplica — expediente justificado'),
                'transportPermit' => (string) ($expediente->nro_permiso_movilizacion ?: 'No aplica — expediente justificado'),
            ]);
        } catch (\DomainException $error) {
            $this->rechazarMatriz($error->getMessage());

            return;
        } catch (\Throwable $error) {
            report($error);
            $this->rechazarMatriz('No se pudo leer el Excel. Comprueba que sea un archivo .xlsx válido.');

            return;
        }
        $campos = $parseado['campos'];
        $registros = $parseado['registros'];
        if ($registros === []) {
            $this->rechazarMatriz('El Excel debe incluir las cabeceras de la matriz y al menos una fila de datos.');

            return;
        }
        foreach ($registros as $numeroRegistro => $registro) {
            if (trim((string) ($registro['scientificName'] ?? '')) === '') {
                $this->rechazarMatriz('El registro '.($numeroRegistro + 1).' no contiene un nombre científico. Completa su clasificación y vuelve a subir el Excel.');

                return;
            }
        }

        $this->camposDwCPresentes = $campos;

        $this->camposDwCCriticos = $parseado['criticos'];
        $this->camposDwCRecomendados = $parseado['recomendados'];

        $cargar = app(CargarMatrizEspeciesHandler::class);

        try {
            $output = ($cargar)(new CargarMatrizEspeciesInput(
                solicitudId: $this->solicitudId,
                camposDwCPresentes: array_fill_keys($campos, true),
                camposCriticos: $this->camposDwCCriticos,
                camposRecomendados: $this->camposDwCRecomendados,
                registros: $registros,
            ));
        } catch (CamposDwCFaltantesException $e) {
            $this->rechazarMatriz($e->getMessage());
            $this->camposDwCRecomendadosFaltantes = array_values(array_filter(
                $this->camposDwCRecomendados,
                fn (string $campo) => ! in_array($campo, $this->camposDwCPresentes, true)
            ));

            return;
        } catch (CamposObligatoriosVaciosException $e) {
            // Campos obligatorios (críticos) con celdas vacías: se bloquea la carga
            // y se listan las filas/campos para que el depositante los complete.
            $this->rechazarMatriz($e->getMessage());
            $this->camposObligatoriosVacios = $e->violaciones();

            return;
        }

        $this->matrizId = $output->matrizId;
        $this->estadoMatriz = $output->estadoMatriz->value;
        $this->validacionTipograficaAplicada = $output->validacionTipograficaAplicada;
        $this->totalRegistros = $output->totalRegistros;
        $this->camposDwCRecomendadosFaltantes = $output->camposRecomendadosFaltantes;
        $this->matrizCargada = true;
        $this->registrosMatriz = $registros;
        $this->archivoMatrizNombre = $this->archivoMatriz->getClientOriginalName();
        $this->fuenteMatriz = 'excel';
        // Un Excel confirmado es la fuente del paso. Evita que el formulario
        // histórico de una sola fila lo sobrescriba al avanzar o reanudar.
        $this->registrosNativos = $registros;
        $this->registroNativo['scientificName'] = '';
        $this->taxonSeleccionado = [];

        $repo = app(MatrizEspeciesRepositoryInterface::class);
        $matriz = $repo->buscarPorId(MatrizEspeciesId::from($this->matrizId));

        $this->poblarEstadosRegistros($matriz, $registros);
        $this->persistirEstadoWizard();
    }

    /** Busca taxones controlados primero en PostgreSQL y completa con GBIF Species. */
    public function updatedBusquedaTaxon(): void
    {
        $consulta = trim($this->busquedaTaxon);
        $this->opcionesTaxones = [];
        if (($this->taxonSeleccionado['nombre'] ?? null) !== $consulta) {
            $this->taxonSeleccionado = [];
            $this->registroNativo['scientificName'] = '';
        }
        if (mb_strlen($consulta) < 3) {
            return;
        }

        $patronConsulta = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $consulta);
        $locales = TaxonEloquentModel::query()
            ->where('nombre_cientifico', 'ilike', '%'.$patronConsulta.'%')
            ->where('estado', 'activo')
            ->orderBy('nombre_cientifico')
            ->limit(8)
            ->get(['id', 'nombre_cientifico', 'rango', 'autor', 'epiteto_infraespecifico'])
            ->map(fn ($taxon): array => [
                'nombre' => $taxon->nombre_cientifico,
                'rango' => $taxon->rango,
                'fuente' => 'Catálogo EPN',
                'taxonID' => 'EPN:'.$taxon->id,
                'scientificNameAuthorship' => $taxon->autor,
                'infraspecificEpithet' => $taxon->epiteto_infraespecifico,
            ])->all();

        $remotos = $locales !== [] ? [] : Cache::remember('gbif-search:'.md5(mb_strtolower($consulta)), now()->addDays(7), function () use ($consulta): array {
            try {
                return Http::timeout(8)->get('https://api.gbif.org/v1/species/search', [
                    'q' => $consulta,
                    'kingdom' => 'Animalia',
                    'limit' => 10,
                ])->throw()->collect('results')
                    ->filter(fn ($item): bool => ($item['taxonomicStatus'] ?? null) === 'ACCEPTED')
                    ->map(fn ($item): array => [
                        'nombre' => (string) ($item['canonicalName'] ?? $item['scientificName'] ?? ''),
                        'scientificName' => (string) ($item['scientificName'] ?? $item['canonicalName'] ?? ''),
                        'rango' => mb_strtolower((string) ($item['rank'] ?? 'taxón')),
                        'fuente' => 'GBIF Backbone',
                        'taxonID' => isset($item['key']) ? 'https://www.gbif.org/species/'.$item['key'] : null,
                        'gbifKey' => $item['key'] ?? null,
                        'acceptedUsageKey' => $item['acceptedKey'] ?? $item['key'] ?? null,
                        'parentKey' => $item['parentKey'] ?? null,
                        'acceptedNameUsage' => $item['accepted'] ?? $item['scientificName'] ?? null,
                        'acceptedNameUsageID' => (isset($item['acceptedKey']) || isset($item['key']))
                            ? 'https://www.gbif.org/species/'.($item['acceptedKey'] ?? $item['key'])
                            : null,
                        'nameAccordingTo' => 'GBIF Backbone Taxonomy',
                        'nameAccordingToID' => 'https://www.gbif.org/species/search',
                        'taxonomicStatus' => $item['taxonomicStatus'] ?? null,
                        'kingdom' => $item['kingdom'] ?? null,
                        'phylum' => $item['phylum'] ?? null,
                        'class' => $item['class'] ?? null,
                        'order' => $item['order'] ?? null,
                        'family' => $item['family'] ?? null,
                        'genus' => $item['genus'] ?? null,
                        'specificEpithet' => $item['specificEpithet'] ?? null,
                        'scientificNameAuthorship' => $item['authorship'] ?? null,
                        'respuestaFuente' => $item,
                    ])->filter(fn (array $item): bool => $item['nombre'] !== '')
                    ->values()->all();
            } catch (\Throwable) {
                return [];
            }
        });

        $unicos = [];
        foreach ([...$locales, ...$remotos] as $opcion) {
            $unicos[mb_strtolower($opcion['nombre'])] ??= $opcion;
        }
        $this->opcionesTaxones = array_slice(array_values($unicos), 0, 12);
        $this->persistirTaxonesGbif($this->opcionesTaxones);
    }

    public function seleccionarTaxon(string $nombre): void
    {
        $opcion = collect($this->opcionesTaxones)->first(
            fn (array $opcion): bool => $opcion['nombre'] === $nombre
        );
        if (! is_array($opcion)) {
            $this->addError('registroNativo.scientificName', 'Selecciona un taxón de la lista EPN/GBIF.');

            return;
        }

        $this->registroNativo['scientificName'] = $nombre;
        $this->taxonSeleccionado = $opcion;
        $this->busquedaTaxon = $nombre;
        $this->opcionesTaxones = [];
        $this->resetErrorBag('registroNativo.scientificName');
    }

    public function agregarRegistroNativo(): void
    {
        $this->validate([
            'registroNativo.scientificName' => ['required', 'string', 'max:255'],
            'registroNativo.recordNumber' => ['required', 'string', 'max:120', 'regex:/^[A-Za-z]{2,8}(?:-?[A-Za-z0-9]{1,16}){1,4}$/'],
            'registroNativo.origin' => ['required', 'in:research,consulting'],
            'registroNativo.identifiedBy' => ['required', 'string', 'max:255'],
            'registroNativo.dateIdentified' => ['required', 'date'],
            'registroNativo.researchPermit' => ['required', 'string', 'max:255'],
            'registroNativo.transportPermit' => ['required', 'string', 'max:255'],
            'registroNativo.decimalLatitude' => ['required', 'numeric', 'between:-90,90'],
            'registroNativo.decimalLongitude' => ['required', 'numeric', 'between:-180,180'],
            'registroNativo.verbatimLocality' => ['nullable', 'string', 'max:2000'],
            'registroNativo.country' => ['required', 'string', 'max:120'],
            'registroNativo.eventDate' => ['required', 'date'],
            'registroNativo.recordedBy' => ['required', 'string', 'max:255'],
            'registroNativo.individualCount' => ['required', 'integer', 'min:1', 'max:1000000'],
            'registroNativo.samplingProtocol' => ['required', 'string', 'max:120'],
            'registroNativo.preparations' => ['required', 'in:dry_pin,ethanol,slide,other'],
        ], [
            'registroNativo.individualCount.min' => 'Ingresa un número mayor que cero',
        ], [
            'registroNativo.scientificName' => 'taxón científico',
            'registroNativo.recordNumber' => 'código de campo',
            'registroNativo.origin' => 'origen del material',
            'registroNativo.identifiedBy' => 'identificado por',
            'registroNativo.dateIdentified' => 'fecha de identificación',
            'registroNativo.researchPermit' => 'permiso de investigación',
            'registroNativo.transportPermit' => 'permiso de transporte',
            'registroNativo.decimalLatitude' => 'latitud decimal',
            'registroNativo.decimalLongitude' => 'longitud decimal',
            'registroNativo.verbatimLocality' => 'localidad',
            'registroNativo.country' => 'país',
            'registroNativo.eventDate' => 'fecha de colecta',
            'registroNativo.recordedBy' => 'colector',
            'registroNativo.individualCount' => 'número de individuos',
            'registroNativo.samplingProtocol' => 'método de colecta',
            'registroNativo.preparations' => 'preparación del material',
        ]);

        if (($this->taxonSeleccionado['nombre'] ?? null) !== $this->registroNativo['scientificName']) {
            $this->addError('registroNativo.scientificName', 'Busca y selecciona el nombre científico desde EPN/GBIF.');

            return;
        }

        if (collect($this->registrosNativos)->contains(
            fn (array $registro): bool => $registro['recordNumber'] === $this->registroNativo['recordNumber']
                && mb_strtolower((string) ($registro['scientificName'] ?? ''))
                    === mb_strtolower((string) $this->registroNativo['scientificName'])
        )) {
            $this->addError('registroNativo.recordNumber', 'Ese taxón ya fue agregado para el mismo código de campo. Un lote sí puede contener varios taxones distintos.');

            return;
        }

        $this->registrosNativos[] = $this->completarFilaPlantillaV2($this->registroNativo, $this->taxonSeleccionado);
        $this->registroNativo = array_replace($this->registroNativo, [
            'scientificName' => '',
            'recordNumber' => '',
            'dateIdentified' => '',
            'decimalLatitude' => '',
            'decimalLongitude' => '',
            'eventDate' => '',
            'individualCount' => 1,
        ]);
        $this->taxonSeleccionado = [];
        $this->busquedaTaxon = '';
        $this->opcionesTaxones = [];
        $this->seleccionarSiguienteMuestraDetectada();
    }

    public function eliminarRegistroNativo(int $indice): void
    {
        if (! array_key_exists($indice, $this->registrosNativos)) {
            return;
        }
        unset($this->registrosNativos[$indice]);
        $this->registrosNativos = array_values($this->registrosNativos);
        $this->matrizCargada = false;
        $this->estadoMatriz = '';
    }

    public function guardarMatrizNativa(): void
    {
        if ($this->registrosNativos === []) {
            $this->mostrarToast('Agrega al menos un registro biológico.', 'warning');

            return;
        }

        $campos = array_values(array_unique(array_merge(...array_map('array_keys', $this->registrosNativos))));
        $this->camposDwCPresentes = $campos;
        $catalogo = app(CatalogoCuraduriaPort::class);
        $this->camposDwCCriticos = $catalogo->camposCriticos($this->solicitudId ?? '');
        $this->camposDwCRecomendados = $catalogo->camposRecomendados($this->solicitudId ?? '');

        try {
            $output = DB::transaction(function () use ($campos) {
                if ($this->matrizId) {
                    MatrizEspeciesEloquentModel::where('id', $this->matrizId)
                        ->where('solicitud_id', $this->solicitudId)->delete();
                }

                return app(CargarMatrizEspeciesHandler::class)(new CargarMatrizEspeciesInput(
                    solicitudId: $this->solicitudId,
                    camposDwCPresentes: array_fill_keys($campos, true),
                    camposCriticos: $this->camposDwCCriticos,
                    camposRecomendados: $this->camposDwCRecomendados,
                    registros: $this->registrosNativos,
                ));
            });
        } catch (CamposDwCFaltantesException|CamposObligatoriosVaciosException $e) {
            $this->errorMatriz = $e->getMessage();
            $this->matrizCargada = true;

            return;
        }

        $this->matrizId = $output->matrizId;
        $this->estadoMatriz = $output->estadoMatriz->value;
        $this->validacionTipograficaAplicada = $output->validacionTipograficaAplicada;
        $this->totalRegistros = $output->totalRegistros;
        $this->camposDwCRecomendadosFaltantes = $output->camposRecomendadosFaltantes;
        $this->matrizCargada = true;
        $this->errorMatriz = '';
        $this->registrosMatriz = $this->registrosNativos;

        $matriz = app(MatrizEspeciesRepositoryInterface::class)->buscarPorId(MatrizEspeciesId::from($this->matrizId));
        $this->poblarEstadosRegistros($matriz, $this->registrosNativos);
        $this->persistirEstadoWizard();
    }

    /**
     * Pobla $estadosRegistros usando los IDs reales de la entidad MatrizEspecies.
     *
     * @param  array<int, array<string, mixed>>  $csvRegistros  Filas del CSV (solo en carga inicial, vacío en restauración)
     */
    private function poblarEstadosRegistros(MatrizEspecies $matriz, array $csvRegistros = [], bool $actualizar = true): void
    {
        // Al reemplazar una matriz, los IDs anteriores dejan de pertenecer al formulario.
        $this->estadosRegistros = [];
        $registros = $matriz->registros();
        $huboActualizacionEntidad = false;
        if ($actualizar) {
            $normalizador = app(NormalizadorCamposDwC::class);
            foreach ($registros as $registro) {
                $huboActualizacionEntidad = $registro->revalidarPrecisionCoordenadas($normalizador) || $huboActualizacionEntidad;
            }
        }

        if ($this->tipoTramite === TipoTramite::Donacion->value) {
            $i = 0;

            foreach ($registros as $id => $registro) {
                $csvRow = $csvRegistros[$i] ?? [];
                $this->estadosRegistros[$id] = [
                    'catalogoId' => $csvRow['catalogNumber'] ?? null,
                    'especieIngresada' => $registro->nombreCientifico(),
                    'estado' => 'Validado Técnicamente',
                    'especieSugerida' => null,
                    'especiesSugeridas' => [],
                    'especieCorregida' => null,
                    'noCatalogado' => false,
                    'motivoJustificacion' => null,
                    'comentarioJustificacion' => null,
                    'advertencias' => array_values(array_filter(
                        $registro->normalizaciones(),
                        fn (array $n) => ! empty($n['invalido'])
                    )),
                ];
                $i++;
            }
            if ($huboActualizacionEntidad) {
                app(MatrizEspeciesRepositoryInterface::class)->guardar($matriz);
            }

            return;
        }

        $porConsultar = [];
        foreach ($registros as $id => $registro) {
            if (! $registro->estado()->equals(EstadoRegistroEspecimen::Pendiente)) {
                continue;
            }
            if ($actualizar && $this->fuenteMatriz === 'excel'
                && EsquemaMatriz::identificacionParcial($registro->datosDwC(), $registro->nombreCientifico())) {
                if (! $matriz->aceptarIdentificacionConSp($id)) {
                    $matriz->mantenerNombreOriginal($id, RegistroEspecimen::MOTIVO_REVISION_IDENTIFICACION_PARCIAL);
                }
                $huboActualizacionEntidad = true;
            } else {
                $porConsultar[$id] = $registro->nombreCientifico();
            }
        }
        $resultados = [];
        if ($porConsultar !== []) {
            $respuesta = app(ValidacionTaxonomicaPort::class)->validarEspecies(array_values($porConsultar));
            $ids = array_keys($porConsultar);
            foreach ($respuesta as $posicion => $resultado) {
                if (isset($ids[$posicion])) {
                    $resultados[$ids[$posicion]] = $resultado;
                }
            }
        }

        $i = 0;

        foreach ($registros as $id => $registro) {
            $csvRow = $csvRegistros[$i] ?? [];
            $validacion = $resultados[$id] ?? ['estado' => 'no_verificado', 'sugerencia' => null, 'sugerencias' => []];
            $estadoEntidad = $registro->estado();

            // Si el registro ya fue resuelto (sugerencia aceptada o hallazgo justificado),
            // usar el estado de la entidad en vez de re-consultar GBIF.
            if (! $estadoEntidad->equals(EstadoRegistroEspecimen::Pendiente)) {
                $this->estadosRegistros[$id] = [
                    'catalogoId' => $csvRow['catalogNumber'] ?? null,
                    'especieIngresada' => $registro->nombreCientifico(),
                    'estado' => $estadoEntidad->value,
                    'especieSugerida' => null,
                    'especiesSugeridas' => [],
                    'especieCorregida' => $registro->nombreCorregido(),
                    'noCatalogado' => $registro->esNoCatalogado(),
                    'motivoJustificacion' => $registro->motivoJustificacion(),
                    'comentarioJustificacion' => $registro->comentarioJustificacion(),
                    'advertencias' => array_values(array_filter(
                        $registro->normalizaciones(),
                        fn (array $n) => ! empty($n['invalido'])
                    )),
                ];

                if ($registro->motivoJustificacion() !== null) {
                    $this->motivosJustificacion[$id] = $registro->motivoJustificacion();
                }

                if ($registro->comentarioJustificacion() !== null) {
                    $this->comentariosJustificacion[$id] = $registro->comentarioJustificacion();
                }
            } else {
                $estado = match ($validacion['estado']) {
                    'catalogado' => 'Validado Técnicamente',
                    'inconsistencia_tipografica' => 'Pendiente',
                    'no_catalogado' => 'Pendiente',
                    'no_verificado' => 'Validación Manual por Curaduría',
                    default => 'Pendiente',
                };

                $esNoCatalogado = $validacion['estado'] === 'no_catalogado';

                // La validación exacta debe quedar en el agregado, no solo en el
                // estado visual de Livewire: el envío vuelve a comprobar la matriz
                // desde persistencia para impedir saltarse este paso.
                if ($actualizar && $validacion['estado'] === 'catalogado') {
                    $matriz->validarRegistroCatalogado($id);
                    $huboActualizacionEntidad = true;
                }
                if ($actualizar && $validacion['estado'] === 'no_verificado') {
                    $matriz->mantenerNombreOriginal($id, 'GBIF no disponible; requiere revisión taxonómica de curaduría.');
                    $huboActualizacionEntidad = true;
                }

                // Sincronizar el flag noCatalogado en la entidad para que el guard
                // de justificar() funcione correctamente.
                if ($actualizar && $esNoCatalogado && ! $registro->esNoCatalogado()) {
                    $matriz->marcarRegistroNoCatalogado($id);
                    $huboActualizacionEntidad = true;
                }

                $this->estadosRegistros[$id] = [
                    'catalogoId' => $csvRow['catalogNumber'] ?? null,
                    'especieIngresada' => $registro->nombreCientifico(),
                    'estado' => $estado,
                    'especieSugerida' => $validacion['sugerencia'],
                    'especiesSugeridas' => $validacion['sugerencias'] ?? ($validacion['sugerencia'] !== null ? [$validacion['sugerencia']] : []),
                    'especieCorregida' => null,
                    'noCatalogado' => $esNoCatalogado || $validacion['estado'] === 'no_verificado',
                    'motivoJustificacion' => $validacion['estado'] === 'no_verificado'
                        ? 'GBIF no disponible; requiere revisión taxonómica de curaduría.' : null,
                    'comentarioJustificacion' => null,
                    'advertencias' => array_values(array_filter(
                        $registro->normalizaciones(),
                        fn (array $n) => ! empty($n['invalido'])
                    )),
                ];
            }

            $i++;
        }

        // Persistir los flags noCatalogado actualizados en la entidad
        if ($huboActualizacionEntidad) {
            $repo = app(MatrizEspeciesRepositoryInterface::class);
            $repo->guardar($matriz);
            $this->estadoMatriz = $matriz->estado()->value;
        }
    }

    private function rechazarMatriz(string $mensaje): void
    {
        $this->errorMatriz = $mensaje;
        $this->mostrarToast($mensaje, 'error');
    }

    /**
     * Elimina la matriz de especies cargada actualmente.
     */
    public function eliminarMatriz(): void
    {
        if ($this->matrizId === null || $this->solicitudId === null) {
            return;
        }

        DB::transaction(function (): void {
            $solicitud = SolicitudDepositoEloquentModel::query()->whereKey($this->solicitudId)
                ->where('investigador_id', (string) auth()->id())->lockForUpdate()->firstOrFail();
            abort_unless(in_array($solicitud->estado, [EstadoSolicitudDeposito::EnBorrador->value, EstadoSolicitudDeposito::RequiereCorreccion->value], true), 409);
            abort_unless($solicitud->matriz_id === $this->matrizId, 409);

            MatrizEspeciesEloquentModel::whereKey($this->matrizId)->where('solicitud_id', $solicitud->id)->delete();

            $this->reset([
                'archivoMatriz', 'archivoMatrizNombre', 'matrizCargada', 'matrizId', 'fuenteMatriz', 'estadoMatriz',
                'errorMatriz', 'totalRegistros', 'camposDwCPresentes', 'camposDwCCriticos', 'camposDwCRecomendados',
                'camposDwCRecomendadosFaltantes', 'camposObligatoriosVacios', 'registrosMatriz', 'estadosRegistros',
                'registrosNativos', 'registroNativo', 'busquedaTaxon', 'taxonSeleccionado', 'validacionTipograficaAplicada',
            ]);
            $this->pasosCompletados = array_values(array_diff($this->pasosCompletados, [7, 8]));
            $this->persistirEstadoWizard();
        });
        $this->mostrarToast('Excel eliminado de la solicitud.', 'success');
    }

    public function aceptarSugerencia(string $registroId, string $especieCorregida): void
    {
        $handler = app(AceptarSugerenciaTaxonomicaHandler::class);

        $output = ($handler)(new AceptarSugerenciaTaxonomicaInput(
            solicitudId: $this->solicitudId,
            matrizId: $this->matrizId,
            registroId: $registroId,
            especieCorregida: $especieCorregida,
        ));

        if (isset($this->estadosRegistros[$registroId])) {
            $this->estadosRegistros[$registroId]['estado'] = $output->estadoRegistro->value;
            $this->estadosRegistros[$registroId]['especieCorregida'] = $especieCorregida;
        }

        $this->estadoMatriz = $output->estadoMatriz->value;
    }

    public function aceptarTodasLasSugerencias(): void
    {
        foreach ($this->estadosRegistros as $id => $reg) {
            if ($reg['estado'] === 'Pendiente' && $reg['especieSugerida'] !== null) {
                $this->aceptarSugerencia($id, $reg['especieSugerida']);
            }
        }

        $this->dispatch('modal-close', name: 'confirmar-aceptar-todas');
    }

    /** Conserva el nombre enviado y deja constancia para revisión curatorial. */
    public function mantenerNombreOriginal(string $registroId): void
    {
        $motivo = 'Nombre verificado por el investigador';
        $comentario = trim((string) ($this->comentariosJustificacion[$registroId] ?? '')) ?: null;

        $output = app(MantenerNombreTaxonomicoOriginalHandler::class)(
            new MantenerNombreTaxonomicoOriginalInput(
                solicitudId: $this->solicitudId,
                matrizId: $this->matrizId,
                registroId: $registroId,
                motivoJustificacion: $motivo,
                comentarioJustificacion: $comentario,
            ),
        );

        $this->motivosJustificacion[$registroId] = $motivo;

        if (isset($this->estadosRegistros[$registroId])) {
            $this->estadosRegistros[$registroId]['estado'] = $output->estadoRegistro->value;
            $this->estadosRegistros[$registroId]['motivoJustificacion'] = $motivo;
            $this->estadosRegistros[$registroId]['comentarioJustificacion'] = $comentario;
            $this->estadosRegistros[$registroId]['noCatalogado'] = true;
        }

        $this->estadoMatriz = $output->estadoMatriz->value;
        $this->mostrarToast('Nombre original conservado. Se derivará a revisión de curaduría.', 'success');
    }

    /**
     * Justifica un hallazgo no catalogado. El depositante puede elegir un motivo,
     * escribir un comentario para curaduría, o ambos: con cualquiera de los dos basta.
     * Si solo deja comentario, se asigna el motivo neutro por defecto.
     */
    public function justificar(string $registroId): void
    {
        $motivo = trim((string) ($this->motivosJustificacion[$registroId] ?? ''));
        $comentario = trim((string) ($this->comentariosJustificacion[$registroId] ?? '')) ?: null;

        if ($motivo === '' && $comentario === null) {
            $this->mostrarToast('Elige un motivo o escribe un comentario para justificar.');

            return;
        }

        if ($motivo === '') {
            $motivo = self::MOTIVO_JUSTIFICACION_NEUTRO;
            $this->motivosJustificacion[$registroId] = $motivo;
        }

        $output = app(JustificarHallazgoTaxonomicoHandler::class)(new JustificarHallazgoTaxonomicoInput(
            solicitudId: $this->solicitudId,
            matrizId: $this->matrizId,
            registroId: $registroId,
            motivoJustificacion: $motivo,
            comentarioJustificacion: $comentario,
        ));

        if (isset($this->estadosRegistros[$registroId])) {
            $this->estadosRegistros[$registroId]['estado'] = $output->estadoRegistro->value;
            $this->estadosRegistros[$registroId]['motivoJustificacion'] = $motivo;
            $this->estadosRegistros[$registroId]['comentarioJustificacion'] = $comentario;
        }

        $this->estadoMatriz = $output->estadoMatriz->value;
        $this->mostrarToast('Hallazgo justificado. Se derivará a revisión de curaduría.', 'success');
    }

    /**
     * Actualiza la justificación de un registro ya derivado a curaduría (motivo +
     * comentario libre). Si se vacía el motivo, se conserva el neutro por defecto.
     */
    public function actualizarJustificacion(string $registroId): void
    {
        $motivo = trim((string) ($this->motivosJustificacion[$registroId] ?? ''));
        $comentario = trim((string) ($this->comentariosJustificacion[$registroId] ?? '')) ?: null;

        if ($motivo === '') {
            $motivo = self::MOTIVO_JUSTIFICACION_NEUTRO;
            $this->motivosJustificacion[$registroId] = $motivo;
        }

        app(CambiarJustificacionTaxonomicaHandler::class)(new CambiarJustificacionTaxonomicaInput(
            solicitudId: $this->solicitudId,
            matrizId: $this->matrizId,
            registroId: $registroId,
            nuevoMotivo: $motivo,
            comentarioJustificacion: $comentario,
        ));

        if (isset($this->estadosRegistros[$registroId])) {
            $this->estadosRegistros[$registroId]['motivoJustificacion'] = $motivo;
            $this->estadosRegistros[$registroId]['comentarioJustificacion'] = $comentario;
        }

        $this->mostrarToast('Justificación actualizada.', 'success');
    }

    public function deshacerSugerencia(string $registroId): void
    {
        $handler = app(RevertirSugerenciaTaxonomicaHandler::class);

        $output = ($handler)(new RevertirSugerenciaTaxonomicaInput(
            solicitudId: $this->solicitudId,
            matrizId: $this->matrizId,
            registroId: $registroId,
        ));

        if (isset($this->estadosRegistros[$registroId])) {
            $especieOriginal = $this->estadosRegistros[$registroId]['especieIngresada'];

            // Re-consultar validación taxonómica para recuperar la(s) sugerencia(s)
            $validador = app(ValidacionTaxonomicaPort::class);
            $especieSugerida = null;
            $especiesSugeridas = [];

            try {
                $resultados = $validador->validarEspecies([$especieOriginal]);

                if (isset($resultados[0]) && $resultados[0]['estado'] === 'inconsistencia_tipografica') {
                    $especieSugerida = $resultados[0]['sugerencia'];
                    $especiesSugeridas = $resultados[0]['sugerencias'] ?? ($especieSugerida !== null ? [$especieSugerida] : []);
                }
            } catch (\Throwable) {
                // Si GBIF no responde, se muestra como pendiente sin sugerencia
            }

            $this->estadosRegistros[$registroId]['estado'] = $output->estadoRegistro->value;
            $this->estadosRegistros[$registroId]['especieCorregida'] = null;
            $this->estadosRegistros[$registroId]['especieSugerida'] = $especieSugerida;
            $this->estadosRegistros[$registroId]['especiesSugeridas'] = $especiesSugeridas;
        }

        $this->estadoMatriz = $output->estadoMatriz->value;
    }

    public function guardarPasoCinco(): void
    {
        if (! $this->matrizCargada && $this->registroNativo['scientificName'] === '') {
            $this->mostrarToast('Sube la tabla Excel Darwin Core del material para continuar.', 'error');

            return;
        }
        if ($this->archivoMatriz !== null && $this->errorMatriz !== '') {
            $this->mostrarToast('Corrige el archivo Excel y vuelve a subirlo antes de continuar.', 'error');

            return;
        }
        // Un registro se guarda con la acción de avance, sin un segundo botón "Agregar".
        // Los expedientes anteriores con varios registros conservan su matriz completa.
        $filaGuardada = count($this->registrosNativos) === 1 ? $this->registrosNativos[0] : [];
        $detalleCambio = $filaGuardada !== [] && collect($this->registroNativo)->contains(
            fn ($valor, $clave): bool => trim((string) $valor) !== trim((string) ($filaGuardada[$clave] ?? '')),
        );
        if ($this->fuenteMatriz !== 'excel' && count($this->registrosNativos) <= 1
            && (! $this->matrizCargada || $this->errorMatriz !== '' || ($this->registroNativo['scientificName'] !== '' && $detalleCambio))) {
            $formulario = $this->registroNativo;
            $taxon = $this->taxonSeleccionado;
            $busqueda = $this->busquedaTaxon;
            $registrosAnteriores = $this->registrosNativos;
            $this->registrosNativos = [];
            try {
                $this->agregarRegistroNativo();
            } catch (\Throwable $error) {
                $this->registrosNativos = $registrosAnteriores;
                throw $error;
            } finally {
                $this->registroNativo = $formulario;
                $this->taxonSeleccionado = $taxon;
                $this->busquedaTaxon = $busqueda;
            }
            if ($this->registrosNativos === []) {
                $this->registrosNativos = $registrosAnteriores;

                return;
            }
            $this->guardarMatrizNativa();
        }
        if (! $this->matrizCargada && $this->fuenteMatriz !== 'excel') {
            $this->guardarMatrizNativa();
        }
        if (! $this->matrizCargada) {
            $this->mostrarToast('La matriz de especímenes es obligatoria.', 'error');

            return;
        }

        if (! empty($this->errorMatriz)) {
            $this->mostrarToast('Corrige los errores de la matriz antes de continuar.', 'error');

            return;
        }

        $pendientes = array_filter(
            $this->estadosRegistros,
            fn (array $r) => in_array($r['estado'], ['Pendiente', 'No Verificado'], true)
        );

        if (! empty($pendientes)) {
            $this->addError('registroNativo.scientificName', 'Busca y selecciona un taxón verificado desde la lista EPN/GBIF para continuar.');

            return;
        }

        $erroresFormato = array_sum(array_map(
            static fn (array $registro): int => count($registro['advertencias'] ?? []),
            $this->estadosRegistros,
        ));
        if ($erroresFormato > 0) {
            $this->mostrarToast('Corrige los errores de formato indicados en la matriz y vuelve a subir el Excel antes de continuar.', 'error');

            return;
        }

        $this->pasosCompletados = array_values(array_unique([...$this->pasosCompletados, 7]));
        $this->paso = 8;
        $this->persistirEstadoWizard();
    }

    // ── Paso 7 – Envío ───────────────────────────────────────────────────────────

    public function enviarSolicitud(EnviarSolicitudDepositoHandler $handler): void
    {
        $documento = SolicitudDepositoEloquentModel::query()
            ->whereKey($this->solicitudId)
            ->where('investigador_id', (string) auth()->id())
            ->firstOrFail();
        if ($documento?->solicitud_firmada_en === null) {
            $this->addError('solicitudFirmada', 'Firma electrónicamente la solicitud oficial antes de enviarla.');

            return;
        }

        $guardadoFirma = app(ColaFirmasSolicitudR2::class)->registro($documento);
        if ($guardadoFirma !== null && $guardadoFirma->estado !== 'confirmado') {
            $this->mostrarToast('El guardado seguro del PDF firmado sigue pendiente. Se reintentará automáticamente; podrás enviar la solicitud cuando termine.', 'warning');

            return;
        }

        $this->solicitudFirmada = true;

        try {
            $output = ($handler)(new EnviarSolicitudDepositoInput(solicitudId: $this->solicitudId));
        } catch (SolicitudDepositoYaProcesada) {
            $persistida = SolicitudDepositoEloquentModel::query()
                ->whereKey($this->solicitudId)
                ->where('investigador_id', (string) auth()->id())
                ->firstOrFail();
            $this->presentarEstadoPersistido($persistida);

            return;
        }

        $this->estadoFinal = $output->estado->value;
        $this->cargarFechasExpediente($documento->refresh());
        $this->pasosCompletados = array_values(array_unique([...$this->pasosCompletados, 8]));
        $this->paso = 9;
    }

    private function presentarEstadoPersistido(SolicitudDepositoEloquentModel $model): void
    {
        abort_unless($model->investigador_id === (string) auth()->id(), 404);

        $this->solicitudId = $model->id;
        $this->numeroSolicitud = $model->numero;
        $this->tipoTramite = $model->tipo_tramite;
        $this->origenRecoleccion = (string) ($model->origen_recoleccion ?? '');
        $this->situacionRegulatoria = (string) ($model->situacion_regulatoria ?? '');
        $this->provincia = (string) ($model->provincia_origen ?? '');
        $this->localidadOrigenCodigo = (string) ($model->localidad_origen_codigo ?? '');
        $this->finalidadActividad = $model->finalidad_actividad ?? '';
        $this->localidad = (string) ($model->localidad ?? '');
        $this->matrizCargada = $model->matriz_id !== null;
        $this->solicitudFirmada = $model->solicitud_firmada_en !== null;
        $this->estadoFinal = $model->estado;
        $this->cargarFechasExpediente($model);
        $this->modoCorreccion = false;
        $this->comentarioCurador = '';
        $this->borradorRestaurado = false;
        $this->pasosCompletados = [1, 2, 3, 4, 7, 8];
        $this->paso = 9;
        $this->mensajeEstadoSincronizado = match ($model->estado) {
            EstadoSolicitudDeposito::PendienteDeRevisionPorCuraduria->value => 'Esta solicitud ya fue enviada y está pendiente de revisión.',
            EstadoSolicitudDeposito::AprobadaDocumentalmente->value => 'Esta solicitud ya fue aprobada documentalmente.',
            default => 'El expediente cambió en otra sesión. Se muestra su estado actual.',
        };
    }

    // ── Navegación ────────────────────────────────────────────────────────────────

    private function cargarFechasExpediente(SolicitudDepositoEloquentModel $model): void
    {
        $this->fechaRegistroExpediente = FechaEcuador::formatear($model->created_at);
        $this->fechaActualizacionExpediente = FechaEcuador::formatear($model->updated_at);
    }

    /**
     * Retrocede al paso anterior en el wizard.
     */
    public function retroceder(): void
    {
        if ($this->paso > 0) {
            if ($this->paso === 4) {
                $this->extraccionProcesando = false;
                $this->analisisDocumentalCompletado = true;

                if (in_array('N.º Permiso Movilización', $this->datosFaltantes, true)
                    && ! ReglaDocumentacionRequerida::sinPermisosNacionales(
                        $this->tipoTramite, $this->origenRecoleccion, $this->situacionRegulatoria,
                    )
                    && ! in_array('Copia del permiso de movilización', $this->documentosRequeridos, true)
                ) {
                    $this->documentosRequeridos[] = 'Copia del permiso de movilización';
                }
            }

            $this->paso = $this->paso === 7 ? 4 : $this->paso - 1;
            $this->dispatch('close-toast');

            if ($this->paso === 2 && $this->tipoTramite === TipoTramite::Donacion->value) {
                $this->paso = 1;
            }

            $this->persistirEstadoWizard();
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────

    private function mostrarToast(string $message, string $variant = 'warning'): void
    {
        if ($variant === 'success') {
            return;
        }
        $this->dispatch('show-toast', message: $message, variant: $variant);
    }

    /** @param array<string, mixed> $metadatos */
    private function aplicarResultadosDocumentales(array $metadatos): void
    {
        $validacion = is_array($metadatos['validacion_contenido'] ?? null)
            ? $metadatos['validacion_contenido']
            : [];
        $this->estadoValidacionContenido = (string) ($validacion['estado'] ?? '');
        $this->erroresDocumentales = array_values(array_filter($validacion['errores'] ?? [], 'is_string'));
        $this->advertenciasDocumentales = array_values(array_filter($validacion['advertencias'] ?? [], 'is_string'));
        $this->muestrasDetectadas = array_values(array_filter(
            $metadatos['registros_sugeridos'] ?? [],
            static fn (mixed $registro): bool => is_array($registro) && ! empty($registro['recordNumber']),
        ));
    }

    /** Una decisión humana solo resuelve incertidumbres de la misma versión de archivos. */
    private function revisionPreviaFavorableVigente(): bool
    {
        $revision = $this->metadatosExtraccion['revision_documental'] ?? [];
        if (! is_array($revision) || ($revision['estado'] ?? null) !== 'favorable') {
            return false;
        }

        $version = $revision['version_documental_persistida'] ?? $revision['version_documental'] ?? null;

        if (! is_string($version) || ! hash_equals($version, ExtraccionDatosDocumentoJob::huellaDocumental($this->documentosCargados))) {
            return false;
        }

        // Una aprobación humana no es una dispensa general: solo cubre los
        // hallazgos concretos que quedaron registrados al resolverla.
        $alcance = $revision['hallazgos_resueltos'] ?? [];
        if (! is_array($alcance) || $alcance === []) {
            return false;
        }

        return collect($this->erroresDocumentales)->every(
            static fn (string $error): bool => in_array($error, $alcance, true),
        );
    }

    /** @return array<string, mixed> */
    private function datosRevisionDocumental(string $motivo): array
    {
        return [
            'estado' => 'pendiente',
            'solicitada_por' => (string) auth()->id(),
            'solicitada_en' => now()->toIso8601String(),
            'motivo' => $motivo,
            'errores' => $this->erroresDocumentales,
            'advertencias' => $this->advertenciasDocumentales,
            'version_documental' => ExtraccionDatosDocumentoJob::huellaDocumental($this->documentosCargados),
        ];
    }

    private function registrarConfirmacionExtraccion(): void
    {
        if ($this->solicitudId === null) {
            return;
        }

        $valores = $this->datosExtraidos;
        ksort($valores);
        $json = json_encode($valores, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $confirmacion = [
            'estado' => 'confirmada',
            'usuario_id' => (string) auth()->id(),
            'confirmada_en' => now()->toIso8601String(),
            'valores_sha256' => hash('sha256', $json),
        ];

        $this->guardarConfirmacionExtraccion($confirmacion);
    }

    private function invalidarConfirmacionExtraccion(): void
    {
        if ($this->solicitudId === null || $this->metadatosExtraccion === []) {
            return;
        }

        $confirmacion = [
            'estado' => 'pendiente',
            'invalidada_en' => now()->toIso8601String(),
            'invalidada_por' => (string) auth()->id(),
        ];
        $this->guardarConfirmacionExtraccion($confirmacion);
    }

    private function guardarConfirmacionExtraccion(array $confirmacion): void
    {
        DB::transaction(function () use ($confirmacion): void {
            $modelo = SolicitudDepositoEloquentModel::query()->whereKey($this->solicitudId)
                ->where('investigador_id', (string) auth()->id())->lockForUpdate()->firstOrFail();
            $metadatos = $modelo->extraccion_metadatos ?? [];
            $metadatos['confirmacion_humana'] = $confirmacion;
            $modelo->forceFill(['extraccion_metadatos' => $metadatos])->save();
            $this->metadatosExtraccion = $metadatos;
        });
    }

    private function persistirRetiroDocumento(string $nombre): array
    {
        if ($this->solicitudId === null) {
            return [];
        }

        return DB::transaction(function () use ($nombre): array {
            $modelo = SolicitudDepositoEloquentModel::query()
                ->whereKey($this->solicitudId)
                ->where('investigador_id', (string) auth()->id())
                ->lockForUpdate()->firstOrFail();
            abort_unless(in_array($modelo->estado, [EstadoSolicitudDeposito::EnBorrador->value, EstadoSolicitudDeposito::RequiereCorreccion->value], true), 409);
            abort_unless(($modelo->documentos_cargados[$nombre] ?? null) === ($this->documentosCargados[$nombre] ?? null),
                409, 'El documento cambió en otra ventana. Actualiza el expediente antes de retirarlo.');
            $cola = app(ColaFirmasSolicitudR2::class);
            $retiradaEnCola = (bool) config('deposit-storage.signature_async', false);
            if ($retiradaEnCola) {
                $cola->encolarRetiroDocumento($modelo, $nombre);
                $rutas = [];
            } else {
                $rutas = $cola->cancelarDocumento($modelo->id, $nombre);
            }
            $documentos = $modelo->documentos_cargados ?? [];
            $nombres = $modelo->nombres_archivos_originales ?? [];
            $ruta = $documentos[$nombre] ?? null;
            unset($documentos[$nombre], $nombres[$nombre]);
            $firmas = $modelo->firmas_electronicas ?? [];
            $validaciones = $modelo->validacion_archivos ?? [];
            unset($firmas[$nombre], $validaciones[$nombre]);
            $previas = $modelo->validacion_previa_documentos ?? [];
            unset($previas[$nombre]);
            unset($this->rechazosDocumentos[$nombre]);
            $metadatos = $modelo->extraccion_metadatos ?? [];
            $revision = $metadatos['revision_documental'] ?? null;
            if (is_array($revision) && ($revision['estado'] ?? null) !== 'invalidada') {
                $invalida = [...$revision, 'estado' => 'invalidada', 'invalidada_en' => now()->toIso8601String(), 'motivo_invalidacion' => 'El consultor eliminó documentación del expediente.'];
                $metadatos['revision_documental'] = $invalida;
                $metadatos['revision_documental_historial'] = [...($metadatos['revision_documental_historial'] ?? []), $invalida];
            }
            $modelo->forceFill([
                'documentos_cargados' => $documentos,
                'nombres_archivos_originales' => $nombres,
                'documentos_procesados' => [],
                'firmas_electronicas' => $firmas,
                'validacion_archivos' => $validaciones,
                'validacion_previa_documentos' => $previas,
                'extraccion_estado' => null,
                'extraccion_metadatos' => $metadatos,
            ])->save();
            $this->documentosCargados = $documentos;
            $this->nombresArchivosOriginales = $nombres;
            $this->firmasElectronicas = $firmas;
            $this->validacionArchivos = $validaciones;

            return $retiradaEnCola ? [] : array_values(array_unique([...$rutas, ...(is_string($ruta) && $ruta !== '' ? [$ruta] : [])]));
        });
    }

    public function usarMuestraDetectada(string $codigo): void
    {
        $muestra = collect($this->muestrasDetectadas)->first(
            static fn (array $item): bool => ($item['recordNumber'] ?? null) === $codigo,
        );
        if (! is_array($muestra)) {
            return;
        }

        $this->registroNativo = array_replace($this->registroNativo, array_filter([
            'recordNumber' => $muestra['recordNumber'] ?? null,
            'researchPermit' => $muestra['researchPermit'] ?? null,
            'transportPermit' => $muestra['transportPermit'] ?? null,
            'verbatimLocality' => $muestra['verbatimLocality'] ?? null,
        ], static fn (mixed $valor): bool => is_string($valor) && trim($valor) !== ''));
    }

    private function seleccionarSiguienteMuestraDetectada(): void
    {
        $utilizados = array_column($this->registrosNativos, 'recordNumber');
        foreach ($this->muestrasDetectadas as $muestra) {
            $codigo = (string) ($muestra['recordNumber'] ?? '');
            if ($codigo !== '' && ! in_array($codigo, $utilizados, true)) {
                $this->usarMuestraDetectada($codigo);

                return;
            }
        }
    }

    public function updatedRegistroNativo(mixed $valor, string $campo): void
    {
        if ($campo !== 'country' || ! is_string($valor)) {
            return;
        }

        $seleccion = collect($this->catalogoPaises)->first(
            static fn (array $item): bool => $item['nombre'] === $valor,
        );
        if (is_array($seleccion)) {
            $this->registroNativo['countryCode'] = $seleccion['codigo'];
            $this->registroNativo['continent'] = $seleccion['continente'] === 'América del Sur'
                ? 'South America'
                : $seleccion['continente'];
        }
    }

    /** @param array<string, mixed> $fila @param array<string, mixed> $taxon @return array<string, mixed> */
    private function completarFilaPlantillaV2(array $fila, array $taxon): array
    {
        $fechaColecta = (string) ($fila['eventDate'] ?? '');
        $partesFecha = $fechaColecta !== '' ? date_parse($fechaColecta) : [];
        $nombre = (string) ($taxon['nombre'] ?? $fila['scientificName'] ?? '');
        $rango = mb_strtolower((string) ($taxon['rango'] ?? ''));
        $partesNombre = preg_split('/\s+/u', trim($nombre)) ?: [];
        $epiteto = in_array($rango, ['species', 'especie', 'subspecies', 'subespecie'], true)
            ? ($partesNombre[1] ?? null)
            : null;

        $defaults = [
            'origin' => 'research',
            'type' => 'PhysicalObject',
            'language' => 'es',
            'license' => 'https://creativecommons.org/licenses/by-nc/4.0/',
            'rightsHolder' => 'Museo de Historia Natural Gustavo Orcés V — Escuela Politécnica Nacional',
            'accessRights' => 'https://creativecommons.org/licenses/by-nc/4.0/',
            'institutionID' => 'bd33fb5b-71da-43c7-9ed0-c95cbc7a5383',
            'collectionID' => '914603d1-c523-42ef-84d4-82b9b246216a',
            'institutionCode' => 'MHNGOV',
            'collectionCode' => 'MEPN-INV',
            'datasetName' => 'Colección de Invertebrados MEPN',
            'ownerInstitutionCode' => 'EPN',
            'basisOfRecord' => 'PreservedSpecimen',
            'occurrenceStatus' => 'present',
            'kingdom' => 'Animalia',
            'nomenclaturalCode' => 'ICZN',
            // El depositante describe material propuesto. Solo el acta final firmada
            // completa la accesion y permite considerarlo parte de la coleccion.
            'disposition' => 'pending accession',
            'geodeticDatum' => 'WGS84',
            'continent' => 'South America',
            'country' => 'Ecuador',
            'countryCode' => 'EC',
            'recordCreatedBy' => auth()->user()->name.', '.now()->translatedFormat('M-Y'),
            'iptUpload' => 'no',
        ];
        $taxonomia = array_filter([
            'taxonID' => $taxon['taxonID'] ?? null,
            'scientificName' => $nombre,
            'taxonRank' => $rango,
            'kingdom' => $taxon['kingdom'] ?? 'Animalia',
            'phylum' => $taxon['phylum'] ?? null,
            'class' => $taxon['class'] ?? null,
            'order' => $taxon['order'] ?? null,
            'family' => $taxon['family'] ?? null,
            'genus' => $taxon['genus'] ?? null,
            'specificEpithet' => $epiteto,
            'infraspecificEpithet' => $taxon['infraspecificEpithet'] ?? null,
            'scientificNameAuthorship' => $taxon['scientificNameAuthorship'] ?? null,
            'acceptedNameUsage' => $taxon['acceptedNameUsage'] ?? null,
            'acceptedNameUsageID' => $taxon['acceptedNameUsageID'] ?? null,
            'nameAccordingTo' => $taxon['nameAccordingTo'] ?? null,
            'nameAccordingToID' => $taxon['nameAccordingToID'] ?? null,
            'taxonomicStatus' => isset($taxon['taxonomicStatus'])
                ? mb_strtolower((string) $taxon['taxonomicStatus'])
                : null,
        ], static fn (mixed $valor): bool => $valor !== null && $valor !== '');
        $fecha = array_filter([
            'year' => $partesFecha['year'] ?? null,
            'month' => $partesFecha['month'] ?? null,
            'day' => $partesFecha['day'] ?? null,
        ], static fn (mixed $valor): bool => is_int($valor) && $valor > 0);

        return array_filter(
            array_replace($defaults, $fila, $taxonomia, $fecha),
            static fn (mixed $valor): bool => $valor !== null && $valor !== '',
        );
    }

    /** @param list<array<string, mixed>> $opciones */
    private function persistirTaxonesGbif(array $opciones): void
    {
        try {
            if (! Schema::hasTable('recepciones.catalogo_taxones_externos')) {
                return;
            }
            $ahora = now();
            $filas = [];
            foreach ($opciones as $opcion) {
                if (($opcion['fuente'] ?? null) !== 'GBIF Backbone' || ! is_numeric($opcion['gbifKey'] ?? null)) {
                    continue;
                }
                $nombre = (string) $opcion['nombre'];
                $partes = preg_split('/\s+/u', $nombre) ?: [];
                $filas[] = [
                    'gbif_key' => (int) $opcion['gbifKey'],
                    'scientific_name' => (string) ($opcion['scientificName'] ?? $nombre),
                    'canonical_name' => $nombre,
                    'rank' => (string) $opcion['rango'],
                    'taxonomic_status' => (string) ($opcion['taxonomicStatus'] ?? 'ACCEPTED'),
                    'kingdom' => $opcion['kingdom'] ?? null,
                    'phylum' => $opcion['phylum'] ?? null,
                    'class' => $opcion['class'] ?? null,
                    'order' => $opcion['order'] ?? null,
                    'family' => $opcion['family'] ?? null,
                    'genus' => $opcion['genus'] ?? null,
                    'specific_epithet' => count($partes) >= 2 ? $partes[1] : null,
                    'accepted_usage_key' => is_numeric($opcion['acceptedUsageKey'] ?? null)
                        ? (int) $opcion['acceptedUsageKey']
                        : null,
                    'parent_key' => is_numeric($opcion['parentKey'] ?? null)
                        ? (int) $opcion['parentKey']
                        : null,
                    'taxon_id' => $opcion['taxonID'] ?? null,
                    'accepted_name_usage' => $opcion['acceptedNameUsage'] ?? null,
                    'accepted_name_usage_id' => $opcion['acceptedNameUsageID'] ?? null,
                    'name_according_to' => $opcion['nameAccordingTo'] ?? null,
                    'name_according_to_id' => $opcion['nameAccordingToID'] ?? null,
                    'respuesta_fuente' => json_encode($opcion['respuestaFuente'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'sincronizado_en' => $ahora,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ];
            }
            if ($filas !== []) {
                DB::table('recepciones.catalogo_taxones_externos')->upsert(
                    $filas,
                    ['gbif_key'],
                    ['scientific_name', 'canonical_name', 'rank', 'taxonomic_status', 'kingdom', 'phylum', 'class', 'order', 'family', 'genus', 'specific_epithet', 'accepted_usage_key', 'parent_key', 'taxon_id', 'accepted_name_usage', 'accepted_name_usage_id', 'name_according_to', 'name_according_to_id', 'respuesta_fuente', 'sincronizado_en', 'updated_at'],
                );
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function cargarCatalogosControlados(): void
    {
        try {
            if (Schema::hasTable('recepciones.catalogo_grupos_invertebrados')) {
                $this->catalogoGrupos = DB::table('recepciones.catalogo_grupos_invertebrados')
                    ->where('activo', true)->orderBy('orden_visual')
                    ->get(['codigo', 'nombre', 'rango_referencia as rango'])
                    ->map(static fn (object $fila): array => (array) $fila)->all();
            }
            if (Schema::hasTable('recepciones.catalogo_paises')) {
                $this->catalogoPaises = DB::table('recepciones.catalogo_paises')
                    ->where('activo', true)->orderBy('orden_visual')
                    ->get(['codigo_iso2 as codigo', 'nombre_es as nombre', 'continente'])
                    ->map(static fn (object $fila): array => (array) $fila)->all();
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $this->catalogoGrupos = $this->catalogoGrupos ?: [
            ['codigo' => 'INSECTA', 'nombre' => 'Insectos', 'rango' => 'class'],
            ['codigo' => 'ARACHNIDA', 'nombre' => 'Arácnidos', 'rango' => 'class'],
            ['codigo' => 'CRUSTACEA', 'nombre' => 'Crustáceos', 'rango' => 'subphylum'],
            ['codigo' => 'MOLLUSCA', 'nombre' => 'Moluscos', 'rango' => 'phylum'],
            ['codigo' => 'ANNELIDA', 'nombre' => 'Anélidos', 'rango' => 'phylum'],
        ];
        $this->catalogoPaises = $this->catalogoPaises ?: [
            ['codigo' => 'EC', 'nombre' => 'Ecuador', 'continente' => 'América del Sur'],
            ['codigo' => 'CO', 'nombre' => 'Colombia', 'continente' => 'América del Sur'],
            ['codigo' => 'PE', 'nombre' => 'Perú', 'continente' => 'América del Sur'],
        ];
    }

    private function invalidarFirmaSolicitud(): void
    {
        if ($this->solicitudId === null) {
            return;
        }
        $invalidada = app(InvalidarFirmaSolicitud::class)(
            $this->solicitudId,
            (string) auth()->id(),
        );
        if (! $invalidada) {
            return;
        }
        $this->solicitudFirmada = false;
        $this->solicitudFirmaMetadata = [];
    }

    // ── Helper público para vistas ────────────────────────────────────────────────

    public function pasoVisible(): int
    {
        return PasosWizardDeposito::numeroVisible($this->paso);
    }

    /** @return list<int> */
    public function pasosCompletadosVisibles(): array
    {
        $completados = [];
        foreach (self::PASOS_VISIBLES as $numero => $paso) {
            if (($paso === 0 && $this->solicitudFirmada)
                || in_array($paso, $this->pasosCompletados, true)) {
                $completados[] = $numero;
            }
        }

        return $completados;
    }

    /**
     * Convierte el nombre de un campo en una clave segura para usar en arrays
     * de Livewire (wire:model). Los puntos y caracteres especiales en el nombre
     * serían interpretados como separadores de anidamiento por Livewire.
     */
    public function claveSegura(string $campo): string
    {
        return preg_replace('/[^a-zA-Z0-9]/', '_', $campo);
    }

    /**
     * Mapea el nombre de un documento a su correspondiente propiedad en la clase.
     *
     * @param  string  $nombre  El nombre del documento.
     *
     * @throws \InvalidArgumentException Si el nombre del documento es desconocido.
     */
    public function propiedadParaDocumento(string $nombre): string
    {
        return match ($nombre) {
            'Formato solicitud depósito' => 'archivoFormatoDeposito',
            'Formato solicitud donación' => 'archivoFormatoDonacion',
            'Copia de la autorización de recolección (MAE)' => 'archivoAutorizacionMae',
            'Copia del permiso de movilización' => 'archivoPermisoMovilizacion',
            'Documento de explicación de motivos y/o carta de justificación (institucional o personal)' => 'archivoCartaJustificacion',
            'Documento de procedencia de los especimenes',
            'Carta de procedencia firmada por el responsable de la colección de origen' => 'archivoCartaProcedencia',
            'Carta de cesión de derechos / origen lícito' => 'archivoCartaCesion',
            default => throw new \InvalidArgumentException("Documento desconocido: {$nombre}"),
        };
    }

    /**
     * Renderiza el componente.
     */
    public function render(): View
    {
        // Los campos del oficio ya tienen mensajes accesibles junto al control.
        $avisos = $this->paso === 0 ? $this->errorBagExcept(self::CAMPOS_OFICIO) : $this->getErrorBag();
        if ($avisos->any()) {
            $this->mostrarToast(implode(' ', array_unique($avisos->all())), 'warning');
        }
        if ($this->solicitudId !== null && $this->paso > 0 && $this->paso < 9
            && ! $this->solicitudInicialFirmada()) {
            $this->paso = 0;
        }

        return view('gestionprestamosrecepciones::investigador.registro-solicitud-deposito', [
            'provinciasCatalogo' => CatalogoTerritorialEcuador::provincias(),
            'localidadesOrigenCatalogo' => $this->localidadOrigenCodigo !== '' ? [$this->localidadOrigenCodigo => $this->localidad] : [],
            'localidadesCatalogo' => $this->valorEditorManual !== '' ? [$this->valorEditorManual => $this->valorEditorManual] : [],
            'institucionesCatalogo' => DB::table('usuarios.instituciones_catalogo')
                ->where('activo', true)->orderBy('nombre')->pluck('nombre')->all(),
            'cargosCatalogo' => DB::table('usuarios.cargos_catalogo')
                ->where('activo', true)->orderBy('nombre')->pluck('nombre')->all(),
        ]);
    }
}
