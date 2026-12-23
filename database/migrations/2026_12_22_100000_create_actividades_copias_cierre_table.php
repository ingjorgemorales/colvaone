<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Usuarios de ColvaOne en copia (CC) de cada actividad del cronograma de cierre:
 * reciben las alertas y los avisos de cambio de estado, y pueden ver la actividad
 * (sin editarla).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('actividades_copias_cierre', function (Blueprint $table) {
            $table->id('id_actividades_copias_cierre');
            $table->foreignId('id_actividades_cierre')
                ->constrained('actividades_cierre', 'id_actividades_cierre')
                ->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['id_actividades_cierre', 'user_id'], 'act_copias_cierre_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('actividades_copias_cierre');
    }
};
