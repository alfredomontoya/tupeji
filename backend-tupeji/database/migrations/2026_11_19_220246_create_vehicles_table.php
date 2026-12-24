<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table): void {
            $table->id();
            $table->string('placa')->unique();
            $table->string('nro_poliza')->unique();
            $table->string('clase')->nullable();
            $table->string('tipo')->nullable();
            $table->string('propietario_ci');
            $table->string('propietario_nombre');
            $table->string('marca');
            $table->string('modelo');
            $table->unsignedSmallInteger('anio');
            $table->string('numero_motor')->nullable();
            $table->string('numero_chasis')->nullable();
            $table->string('cilindrada')->nullable();
            $table->string('traccion')->nullable();
            $table->unsignedTinyInteger('numero_puertas')->nullable();
            $table->string('color');
            $table->string('combustible')->nullable();
            $table->string('potencia')->nullable();
            $table->string('capacidad_carga_tn')->nullable();
            $table->string('capacidad_arrastre_tn')->nullable();
            $table->string('procedencia')->nullable();
            $table->string('pais')->nullable();
            $table->string('radicatoria')->nullable();
            $table->string('servicio')->nullable();
            $table->text('observaciones')->nullable();
            $table->string('estado_poliza', 20)->default('vigente');
            $table->string('aseguradora')->nullable();
            $table->date('fecha_vencimiento')->nullable();
            $table->string('search_blob')->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};
