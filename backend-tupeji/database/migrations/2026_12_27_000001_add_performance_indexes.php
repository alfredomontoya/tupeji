<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Índices compuestos que cubren los filtros y ordenes reales del panel admin. */
    public function up(): void
    {
        if (Schema::hasTable('bot_source_snapshots')) {
            Schema::table('bot_source_snapshots', function (Blueprint $table): void {
                $table->index(['source', 'fetched_at', 'id'], 'bss_source_fetched_id_idx');
            });
        }

        if (Schema::hasTable('vehicles')) {
            Schema::table('vehicles', function (Blueprint $table): void {
                $table->index(['updated_at', 'id'], 'vehicles_updated_id_idx');
            });
        }

        if (Schema::hasTable('consultation_logs')) {
            Schema::table('consultation_logs', function (Blueprint $table): void {
                $table->index(['fecha_hora', 'id'], 'cl_fecha_hora_id_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bot_source_snapshots')) {
            Schema::table('bot_source_snapshots', function (Blueprint $table): void {
                $table->dropIndex('bss_source_fetched_id_idx');
            });
        }

        if (Schema::hasTable('vehicles')) {
            Schema::table('vehicles', function (Blueprint $table): void {
                $table->dropIndex('vehicles_updated_id_idx');
            });
        }

        if (Schema::hasTable('consultation_logs')) {
            Schema::table('consultation_logs', function (Blueprint $table): void {
                $table->dropIndex('cl_fecha_hora_id_idx');
            });
        }
    }
};
