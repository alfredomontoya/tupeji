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
        Schema::create('bsisa_vehicles', function (Blueprint $table): void {
            $table->id();
            $table->string('external_key')->unique();
            $table->string('placa')->index();
            $table->string('barcode')->nullable();
            $table->string('copia_placa')->nullable();
            $table->string('lugar_registro')->nullable();
            $table->date('fecha_registro')->nullable();
            $table->text('mensaje')->nullable();
            $table->json('raw_data')->nullable();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bsisa_vehicles');
    }
};
