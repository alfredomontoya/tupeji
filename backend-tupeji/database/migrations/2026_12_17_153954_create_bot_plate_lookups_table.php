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
        Schema::create('bot_plate_lookups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('telegram_user_id');
            $table->string('identificador');
            $table->string('tipo', 10)->default('PTA');
            $table->string('ruat_status', 20)->default('error');
            $table->string('ruat_error_code')->nullable();
            $table->unsignedBigInteger('ruat_vehicle_id')->nullable();
            $table->unsignedInteger('ruat_total')->default(0);
            $table->string('bsisa_status', 20)->default('error');
            $table->string('bsisa_error_code')->nullable();
            $table->unsignedBigInteger('bsisa_query_id')->nullable();
            $table->unsignedInteger('bsisa_total')->default(0);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamps();

            $table->index('user_id');
            $table->index('telegram_user_id');
            $table->index('identificador');
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bot_plate_lookups');
    }
};
