<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usuarios.permisos_pantalla', function (Blueprint $tabla): void {
            $tabla->string('ruta', 180);
            $tabla->string('rol', 48);
            $tabla->string('control', 180);
            $tabla->string('etiqueta', 120);
            $tabla->string('metodo', 120)->nullable();
            $tabla->string('modo', 12);
            $tabla->uuid('actualizado_por');
            $tabla->timestampsTz();
            $tabla->primary(['ruta', 'rol', 'control']);
        });
        Schema::create('usuarios.controles_pantalla', function (Blueprint $tabla): void {
            $tabla->string('ruta', 180);
            $tabla->string('control', 180);
            $tabla->string('etiqueta', 120);
            $tabla->string('metodo', 120)->nullable();
            $tabla->primary(['ruta', 'control']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usuarios.controles_pantalla');
        Schema::dropIfExists('usuarios.permisos_pantalla');
    }
};
