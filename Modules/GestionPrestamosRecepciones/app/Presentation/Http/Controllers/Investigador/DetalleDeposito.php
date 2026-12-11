<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Presentation\Http\Controllers\Investigador;

use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\GestionPrestamosRecepciones\Application\UseCases\ConsultarDetalleRecepcion\ConsultarDetalleRecepcionHandler;
use Modules\GestionPrestamosRecepciones\Application\UseCases\ConsultarDetalleRecepcion\ConsultarDetalleRecepcionInput;
use Modules\GestionPrestamosRecepciones\Domain\Repositories\MatrizEspeciesRepositoryInterface;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\SolicitudDepositoEloquentModel;
use Modules\GestionPrestamosRecepciones\Infrastructure\Services\IngresoPendienteDeposito;
use Modules\GestionPrestamosRecepciones\Infrastructure\Services\ProgramacionEntregaDeposito;
use Modules\GestionPrestamosRecepciones\Infrastructure\Storage\AlmacenamientoDepositos;
use Modules\GestionPrestamosRecepciones\Presentation\Support\FechaEcuador;

/**
 * Componente Livewire para el detalle de un depósito.
 */
#[Layout('layouts.app', params: ['title' => 'Detalle de Depósito'])]
final class DetalleDeposito extends Component
{
    #[Locked]
    public string $id;

    public bool $mostrarEntrega = false;

    public string $entregaProgramadaPara = '';

    public string $entregaNota = '';

    public string $entregaFrascos = '';

    /**
     * Inicializa el componente.
     */
    public function mount(string $id): void
    {
        $this->id = $id;

        $deposito = SolicitudDepositoEloquentModel::find($id);

        if ($deposito && $deposito->investigador_id !== (string) auth()->id()) {
            abort(403);
        }

        if ($deposito?->entrega_programada_para !== null) {
            $this->entregaProgramadaPara = FechaEcuador::formatear($deposito->entrega_programada_para, 'Y-m-d\\TH:i');
            $this->entregaNota = $deposito->entrega_nota ?? '';
            $this->entregaFrascos = (string) $deposito->entrega_frascos;
        }
    }

    public function anunciarEntrega(ProgramacionEntregaDeposito $programacion): void
    {
        $solicitud = SolicitudDepositoEloquentModel::query()->whereKey($this->id)
            ->where('investigador_id', (string) auth()->id())->firstOrFail();
        abort_unless($solicitud->flujoIngreso()->puedeCoordinarEntrega(), 409);
        $datos = $this->validate([
            'entregaProgramadaPara' => ['required', 'date_format:Y-m-d\\TH:i', 'after_or_equal:'.now(FechaEcuador::ZONA)->format('Y-m-d\\TH:i')],
            'entregaNota' => ['nullable', 'string', 'max:500'],
            'entregaFrascos' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);

        $programacion->anunciar($this->id, auth()->user(), $datos['entregaProgramadaPara'],
            (int) $datos['entregaFrascos'], trim((string) ($datos['entregaNota'] ?? '')) ?: null);

        $this->mostrarEntrega = false;
        $this->dispatch('toast', message: 'Fecha propuesta a Recepción EPN.');
    }

    public function confirmarAlternativa(ProgramacionEntregaDeposito $programacion): void
    {
        $programacion->confirmarAlternativa($this->id, auth()->user());
        $this->dispatch('toast', message: 'Fecha de entrega confirmada.');
    }

    /**
     * Renderiza el componente.
     */
    public function render(
        MatrizEspeciesRepositoryInterface $matrizRepo,
        ConsultarDetalleRecepcionHandler $recepcionHandler,
        AlmacenamientoDepositos $almacenamiento,
    ): View {
        $deposito = SolicitudDepositoEloquentModel::find($this->id);
        $ingresoPendiente = DB::table(IngresoPendienteDeposito::TABLA)->where('solicitud_id', $this->id)->first();
        $matriz = $deposito ? $matrizRepo->buscarPorSolicitudId($this->id) : null;
        // Estado de la recepción física (para exponer la descarga del Acta de Recepción).
        $recepcion = $deposito ? $recepcionHandler->handle(new ConsultarDetalleRecepcionInput($this->id)) : null;
        $rutaActaTransferencia = $deposito?->acta_transferencia_dominio['ruta'] ?? null;
        $actaTransferenciaDisponible = is_string($rutaActaTransferencia)
            && trim($rutaActaTransferencia) !== ''
            && $almacenamiento->existe($rutaActaTransferencia);

        return view('gestionprestamosrecepciones::investigador.detalle-deposito', compact(
            'deposito',
            'ingresoPendiente',
            'matriz',
            'recepcion',
            'actaTransferenciaDisponible',
        ));
    }
}
