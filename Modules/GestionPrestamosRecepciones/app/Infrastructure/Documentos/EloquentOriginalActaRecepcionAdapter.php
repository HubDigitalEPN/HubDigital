<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Infrastructure\Documentos;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\GestionPrestamosRecepciones\Application\Ports\GeneradorActaRecepcionPort;
use Modules\GestionPrestamosRecepciones\Application\Ports\OriginalActaRecepcionPort;
use Modules\GestionPrestamosRecepciones\Application\UseCases\ConsultarDetalleRecepcion\ConsultarDetalleRecepcionOutput;
use Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models\RecepcionLoteEloquentModel;
use Modules\GestionPrestamosRecepciones\Infrastructure\Storage\AlmacenamientoDepositos;

final class EloquentOriginalActaRecepcionAdapter implements OriginalActaRecepcionPort
{
    public function __construct(private readonly AlmacenamientoDepositos $almacenamiento, private readonly GeneradorActaRecepcionPort $generador) {}

    public function materializar(string $solicitudId, string $actorId, ConsultarDetalleRecepcionOutput $recepcion, bool $reemitir = false, ?int $versionEsperada = null, ?array $borrador = null): array
    {
        $referencia = (string) Str::uuid();
        $ruta = "actas/recepcion/original/{$solicitudId}/{$referencia}.pdf";
        $archivoCreado = false;
        try {
            return DB::transaction(function () use ($solicitudId, $actorId, $recepcion, $reemitir, $versionEsperada, $borrador, $referencia, $ruta, &$archivoCreado): array {
                $lote = RecepcionLoteEloquentModel::query()->where('solicitud_deposito_id', $solicitudId)->lockForUpdate()->firstOrFail();
                if ($lote->acta_firmada_ruta !== null || (($reemitir || $borrador !== null) && (int) $lote->acta_original_version !== $versionEsperada)) {
                    throw new \DomainException('El acta cambió o se firmó. Recarga el expediente antes de editar.');
                }
                if (! $reemitir && $lote->acta_original_referencia !== null && ($borrador === null || $lote->acta_borrador == $borrador)) {
                    return $this->sinContenido($this->obtenerVerificado($solicitudId));
                }
                if ($borrador !== null) {
                    $lote->forceFill(['acta_borrador' => $borrador])->save();
                }
                $contenido = $this->generador->generar($recepcion);
                $sha256 = hash('sha256', $contenido);
                $archivoCreado = true;
                $this->almacenamiento->guardarContenido($ruta, $contenido, 'application/pdf');
                $historial = $lote->acta_original_historial ?? [];
                if ($lote->acta_original_referencia !== null) $historial[] = ['referencia' => $lote->acta_original_referencia, 'ruta' => $lote->acta_original_ruta, 'sha256' => $lote->acta_original_sha256, 'version' => (int) $lote->acta_original_version, 'reemplazada_en' => now()->toIso8601String(), 'reemplazada_por' => $actorId, 'motivo' => $borrador === null ? 'reemitida por indisponibilidad del original' : 'borrador editado por Curaduría'];
                $version = max(0, (int) $lote->acta_original_version) + 1;
                $lote->forceFill(['acta_original_referencia' => $referencia, 'acta_original_ruta' => $ruta, 'acta_original_sha256' => $sha256, 'acta_original_version' => $version, 'acta_original_materializada_en' => now(), 'acta_original_historial' => $historial])->save();
                return compact('referencia', 'ruta', 'sha256', 'version');
            });
        } catch (\Throwable $exception) {
            if ($archivoCreado && ! $this->estaReferenciado($solicitudId, $ruta)) $this->almacenamiento->eliminar($ruta);
            throw $exception;
        }
    }

    public function obtenerVerificado(string $solicitudId): array
    {
        $lote = RecepcionLoteEloquentModel::query()->where('solicitud_deposito_id', $solicitudId)->firstOrFail();
        if ($lote->acta_original_referencia === null || $lote->acta_original_ruta === null || $lote->acta_original_sha256 === null) throw new \DomainException('El expediente no conserva un original oficial verificable.');
        if (! $this->almacenamiento->existe($lote->acta_original_ruta)) throw new \DomainException('El original oficial no está disponible. Reemita explícitamente una nueva versión.');
        $contenido = $this->almacenamiento->obtener($lote->acta_original_ruta);
        if (! hash_equals($lote->acta_original_sha256, hash('sha256', $contenido))) throw new \DomainException('La huella del original oficial no coincide con el objeto almacenado.');
        return ['referencia' => $lote->acta_original_referencia, 'ruta' => $lote->acta_original_ruta, 'sha256' => $lote->acta_original_sha256, 'version' => (int) $lote->acta_original_version, 'contenido' => $contenido];
    }

    public function disponible(string $solicitudId): bool { try { $this->obtenerVerificado($solicitudId); return true; } catch (\DomainException) { return false; } }
    public function versionActual(string $solicitudId): int { return (int) (RecepcionLoteEloquentModel::query()->where('solicitud_deposito_id', $solicitudId)->value('acta_original_version') ?? 0); }
    private function estaReferenciado(string $solicitudId, string $ruta): bool { return RecepcionLoteEloquentModel::query()->where('solicitud_deposito_id', $solicitudId)->where('acta_original_ruta', $ruta)->exists(); }
    /** @param array{referencia:string,ruta:string,sha256:string,version:int,contenido:string} $original */
    private function sinContenido(array $original): array { unset($original['contenido']); return $original; }
}
