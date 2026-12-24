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
        Schema::create('bsisa_query_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bsisa_query_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bsisa_vehicle_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->json('raw_snapshot')->nullable();
            $table->timestamps();

            $table->index(['bsisa_query_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bsisa_query_results');
    }
};
