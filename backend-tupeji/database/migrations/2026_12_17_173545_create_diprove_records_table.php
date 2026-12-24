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
        Schema::create('diprove_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('diprove_lookup_id')->nullable()->constrained()->nullOnDelete();
            $table->string('placa')->index();
            $table->string('clase')->nullable();
            $table->string('anio')->nullable();
            $table->string('marca')->nullable();
            $table->string('chasis_vin')->nullable();
            $table->string('motor')->nullable();
            $table->json('datos_tecnicos')->nullable();
            $table->json('resultado_peritaje')->nullable();
            $table->json('foto')->nullable();
            $table->json('pestanas_inferiores')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();

            $table->index('diprove_lookup_id');
            $table->index('updated_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('diprove_records');
    }
};
