<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Presentation\Http\Controllers\Curador;

use App\Enums\RolUsuario;
use App\Models\User;
use App\Support\AccesoMenu;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\GestionPrestamosRecepciones\Application\UseCases\AprobarRecepcionLote\AprobarRecepcionLoteHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\AprobarRecepcionLote\AprobarRecepcionLoteInput;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\ItemVerificacionRecepcion;
use Modules\GestionPrestamosRecepciones\Infrastructure\Notifications\EstadoEntregaNotification;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\SolicitudDepositoEloquentModel as Solicitud;

#[Layout('layouts.app', params: ['title' => 'Registro del contenido recibido'])]
final class ContenidoRecepcion extends Component
{
    private const DECISION_DISCREPANCIA = 'discrepancia_de_contenido';

    #[Locked] public string $id;

    public string $conformidad = '';

    public string $observacion = '';

    public function updatedConformidad(): void
    {
        $this->resetValidation(['conformidad', 'observacion']);
    }

    public function boot(): void
    {
        abort_unless(app(AccesoMenu::class)->permite('prestamos.receptor.depositos', 'recibir'), 403);
    }

    public function mount(string $id): void
    {
        $this->id = $id;
        $this->solicitud();
    }

    private function solicitud(bool $bloquear = false): Solicitud
    {
        $solicitud = ($bloquear ? Solicitud::lockForUpdate() : Solicitud::query())->findOrFail($this->id);
        abort_unless(
            $solicitud->recepcion_qr_en && ! $solicitud->recepcion_qr_rechazada_en && $solicitud->estado === 'Aprobada Documentalmente',
            409,
            'Primero debe aprobarse la recepción del material mediante su QR.',
        );

        return $solicitud;
    }

    public function finalizar(AprobarRecepcionLoteHandler $aprobar): void
    {
        $this->observacion = Str::trim($this->observacion);
        $datos = $this->validate(
            [
                'conformidad' => ['required', 'in:si,no'],
                'observacion' => ['exclude_unless:conformidad,no', 'required', 'string', 'max:3000'],
            ],
            [
                'conformidad.required' => 'Selecciona Sí o No para indicar la conformidad del contenido.',
                'observacion.required' => 'Escribe una observación para registrar la discrepancia.',
                'observacion.max' => 'La observación puede tener hasta 3000 caracteres.',
            ],
        );

        DB::transaction(function () use ($aprobar, $datos): void {
            $solicitud = $this->solicitud(true);
            if ($solicitud->contenido_validado_en) {
                return;
            }

            abort_unless($solicitud->flujoIngreso()->puedeValidarContenido(), 409, 'El expediente no admite validar el contenido.');

            $receptorId = (string) auth()->id();
            if ($datos['conformidad'] === 'no') {
                $ultima = $this->ultimaDiscrepancia($solicitud);
                if (($ultima['actor_id'] ?? null) !== $receptorId || ($ultima['motivo'] ?? null) !== $datos['observacion']) {
                    $solicitud->registrarEventoEntrega(self::DECISION_DISCREPANCIA, $receptorId, $datos['observacion']);
                    User::find($solicitud->investigador_id)?->notify(new EstadoEntregaNotification(
                        $this->id, 'Discrepancia de contenido', $datos['observacion'].' Puedes proponer otra fecha de entrega en el expediente.',
                    ));
                    Notification::send(User::whereHas('roles', fn ($roles) => $roles->whereIn('rol', RolUsuario::codigosPersistidos(RolUsuario::CURADOR)))->get(),
                        new EstadoEntregaNotification($this->id, 'Discrepancia de contenido', $datos['observacion'], 'prestamos.curador.deposito.revisar'));
                }

                return;
            }

            $solicitud->forceFill(['contenido_validado_en' => now(), 'contenido_validado_por' => $receptorId])->save();
            $aprobar(new AprobarRecepcionLoteInput($this->id, $receptorId, [
                ['item' => ItemVerificacionRecepcion::CONFORMIDAD_GLOBAL, 'resultado' => 'Sí'],
            ]));
        });

        if ($datos['conformidad'] === 'no') {
            $this->reset('conformidad', 'observacion');
        }
    }

    private function ultimaDiscrepancia(Solicitud $solicitud, bool $incluirResuelta = false): ?array
    {
        if (! $solicitud->flujoIngreso()->discrepaContenido() && ! ($incluirResuelta && $solicitud->contenido_validado_en)) {
            return null;
        }

        return collect($solicitud->historial_entregas)
            ->last(fn (array $evento): bool => $evento['decision'] === self::DECISION_DISCREPANCIA);
    }

    public function render()
    {
        $solicitud = $this->solicitud();

        return view('gestionprestamosrecepciones::curador.contenido-recepcion', [
            'solicitud' => $solicitud,
            'discrepancia' => $this->ultimaDiscrepancia($solicitud, incluirResuelta: true),
            'filas' => DB::table('recepciones.contenido_recepcion')->where('solicitud_id', $this->id)->orderBy('created_at')->get(),
        ]);
    }
}
