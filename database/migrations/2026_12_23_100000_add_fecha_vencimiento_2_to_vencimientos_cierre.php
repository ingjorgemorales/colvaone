<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Segunda fecha de vencimiento opcional de cada mes (misma actividad, mismo mes y estado).
 * Tiene sus propias alertas: 5 días antes, 1 día antes y el día del vencimiento.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vencimientos_cierre', function (Blueprint $table) {
            $table->date('fecha_vencimiento_2')->nullable()->after('fecha_vencimiento');
        });
    }

    public function down(): void
    {
        Schema::table('vencimientos_cierre', function (Blueprint $table) {
            $table->dropColumn('fecha_vencimiento_2');
        });
    }
};
