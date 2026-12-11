<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Modelo Eloquent para la tabla 'recepciones.recepcion_lotes'.
 *
 * Representa la persistencia de la recepción física de un lote de muestras.
 */
final class RecepcionLoteEloquentModel extends Model
{
    protected $table = 'recepciones.recepcion_lotes';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'solicitud_deposito_id',
        'codigo_qr',
        'tipo_tramite',
        'estado',
        'estado_coleccion',
        'motivo_fallo',
        'accion_correctiva',
        'items_verificacion',
        'observaciones',
        'acta_recepcion',
        'acta_original_sha256',
        'acta_original_version',
        'acta_original_referencia',
        'acta_original_ruta',
        'acta_original_materializada_en',
        'acta_original_historial',
        'acta_firmada_ruta',
        'firmada_en',
        'iniciado_por',
        'iniciado_en',
        'suspendido_por',
        'reanudado_por',
        'reanudado_en',
        'recibido_por',
        'verificado_en',
        'suspendido_en',
        'acta_generada_por',
        'acta_generada_en',
        'firma_metadata',
    ];

    protected $casts = [
        'items_verificacion' => 'array',
        'observaciones' => 'array',
        'acta_recepcion' => 'array',
        'acta_original_materializada_en' => 'datetime',
        'acta_original_historial' => 'array',
        'acta_borrador' => 'array',
        'acta_envio_pendiente_en' => 'datetime',
        'acta_enviada_en' => 'datetime',
        'firmada_en' => 'datetime',
        'iniciado_en' => 'datetime',
        'reanudado_en' => 'datetime',
        'verificado_en' => 'datetime',
        'suspendido_en' => 'datetime',
        'acta_generada_en' => 'datetime',
        'firma_metadata' => 'array',
    ];

    public function actaDisponibleParaDepositante(): bool
    {
        return filled($this->acta_firmada_ruta)
            && ($this->acta_envio_pendiente_en === null || $this->acta_enviada_en !== null);
    }
}
