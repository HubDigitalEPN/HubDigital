<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recepciones.solicitudes_deposito', function (Blueprint $tabla): void {
            $tabla->string('entrega_estado', 24)->nullable();
            $tabla->unsignedInteger('entrega_frascos')->nullable();
            $tabla->unsignedInteger('entrega_frascos_recibidos')->nullable();
        });
        Schema::table('recepciones.recepcion_lotes', function (Blueprint $tabla): void {
            $tabla->jsonb('acta_borrador')->nullable();
            $tabla->timestampTz('acta_envio_pendiente_en')->nullable();
            $tabla->timestampTz('acta_enviada_en')->nullable();
            $tabla->uuid('acta_enviada_por')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('recepciones.recepcion_lotes', fn (Blueprint $tabla) => $tabla->dropColumn([
            'acta_borrador', 'acta_envio_pendiente_en', 'acta_enviada_en', 'acta_enviada_por',
        ]));
        Schema::table('recepciones.solicitudes_deposito', fn (Blueprint $tabla) => $tabla->dropColumn([
            'entrega_estado', 'entrega_frascos', 'entrega_frascos_recibidos',
        ]));
    }
};
