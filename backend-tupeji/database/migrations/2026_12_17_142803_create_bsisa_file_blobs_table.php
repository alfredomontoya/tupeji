<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('bsisa_file_blobs', function (Blueprint $table): void {
            $table->id();
            $table->string('sha256')->unique();
            $table->binary('content');
            $table->string('content_type');
            $table->unsignedInteger('byte_size');
            $table->timestamps();
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `bsisa_file_blobs` MODIFY `content` LONGBLOB NOT NULL');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bsisa_file_blobs');
    }
};
