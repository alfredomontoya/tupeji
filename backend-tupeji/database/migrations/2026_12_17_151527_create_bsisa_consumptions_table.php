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
        Schema::create('bsisa_consumptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bsisa_consumption_query_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('eeess')->nullable();
            $table->string('nit_estacion')->nullable();
            $table->string('departamento')->nullable();
            $table->string('producto')->nullable();
            $table->string('razon_social')->nullable();
            $table->string('nit_consumidor')->nullable();
            $table->string('factura')->nullable();
            $table->string('nro_autorizacion')->nullable();
            $table->string('codigo_control')->nullable();
            $table->string('cantidad')->nullable();
            $table->string('monto_bs')->nullable();
            $table->dateTime('fecha_venta')->nullable();
            $table->string('placa')->nullable();
            $table->json('raw_snapshot')->nullable();
            $table->timestamps();

            $table->index(['bsisa_consumption_query_id', 'position']);
            $table->index('placa');
            $table->index('fecha_venta');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bsisa_consumptions');
    }
};
