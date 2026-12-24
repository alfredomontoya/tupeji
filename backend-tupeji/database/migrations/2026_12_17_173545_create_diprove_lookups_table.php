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
        Schema::create('diprove_lookups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('telegram_user_id');
            $table->string('identificador');
            $table->string('source', 20)->default('diprove');
            $table->string('status', 20)->default('error');
            $table->string('error_code')->nullable();
            $table->text('message')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamp('fetched_at')->nullable();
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
        Schema::dropIfExists('diprove_lookups');
    }
};
