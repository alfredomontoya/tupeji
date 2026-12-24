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
        Schema::table('bot_plate_lookups', function (Blueprint $table): void {
            $table->string('diprove_status', 20)->default('error')->after('bsisa_total');
            $table->string('diprove_error_code')->nullable()->after('diprove_status');
            $table->unsignedBigInteger('diprove_lookup_id')->nullable()->after('diprove_error_code');
            $table->unsignedInteger('diprove_total')->default(0)->after('diprove_lookup_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bot_plate_lookups', function (Blueprint $table): void {
            $table->dropColumn(['diprove_status', 'diprove_error_code', 'diprove_lookup_id', 'diprove_total']);
        });
    }
};
