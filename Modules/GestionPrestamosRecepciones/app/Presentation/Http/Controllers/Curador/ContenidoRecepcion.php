<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Presentation\Http\Controllers\Curador;

use App\Support\AccesoMenu;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\GestionPrestamosRecepciones\Application\UseCases\AprobarRecepcionLote\AprobarRecepcionLoteHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\AprobarRecepcionLote\AprobarRecepcionLoteInput;
use Modules\GestionPrestamosRecepciones\Domain\ValueObjects\ItemVerificacionRecepcion;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\SolicitudDepositoEloquentModel as Solicitud;

#[Layout('layouts.app', params: ['title' => 'Registro del contenido recibido'])]
final class ContenidoRecepcion extends Component
{
    #[Locked] public string $id;

    public string $conformidad = '';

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
        $this->validate(
            ['conformidad' => ['required', 'in:si,no']],
            ['conformidad.required' => 'Selecciona Sí o No para indicar la conformidad del contenido.'],
        );

        if ($this->conformidad === 'no') {
            return;
        }

        DB::transaction(function () use ($aprobar): void {
            $solicitud = $this->solicitud(true);
            if ($solicitud->contenido_validado_en) {
                return;
            }

            abort_unless($solicitud->flujoIngreso()->puedeValidarContenido(), 409, 'El expediente no admite validar el contenido.');

            $receptorId = (string) auth()->id();
            $solicitud->forceFill(['contenido_validado_en' => now(), 'contenido_validado_por' => $receptorId])->save();
            $aprobar(new AprobarRecepcionLoteInput($this->id, $receptorId, [
                ['item' => ItemVerificacionRecepcion::CONFORMIDAD_GLOBAL, 'resultado' => 'Sí'],
            ]));
        });
    }

    public function render()
    {
        return view('gestionprestamosrecepciones::curador.contenido-recepcion', [
            'solicitud' => $this->solicitud(),
            'filas' => DB::table('recepciones.contenido_recepcion')->where('solicitud_id', $this->id)->orderBy('created_at')->get(),
        ]);
    }
}
