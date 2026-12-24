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
        Schema::create('consultation_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('telegram_user_id')->nullable();
            $table->string('username', 80)->nullable();
            $table->string('aplicacion', 20);
            $table->string('dato_consultado', 120);
            $table->string('comando', 40)->nullable();
            $table->string('estatus', 20)->default('ok');
            $table->timestamp('fecha_hora')->useCurrent();
            $table->timestamps();

            $table->index(['user_id', 'fecha_hora']);
            $table->index(['username', 'fecha_hora']);
            $table->index(['aplicacion', 'fecha_hora']);
            $table->index('dato_consultado');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('consultation_logs');
    }
};
