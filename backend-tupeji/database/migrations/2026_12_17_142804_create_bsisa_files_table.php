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
        Schema::create('bsisa_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bsisa_vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bsisa_query_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('blob_id')->constrained('bsisa_file_blobs')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('access_token');
            $table->string('file_name');
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();

            $table->unique(['bsisa_vehicle_id', 'kind', 'access_token']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bsisa_files');
    }
};
