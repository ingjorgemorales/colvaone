<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nombres anteriores de áreas fusionadas o renombradas en Ajustes. La importación
        // del Excel los traduce al área vigente para no volver a crearlas.
        Schema::create('alias_areas_cierre', function (Blueprint $table) {
            $table->id('id_alias_areas_cierre');
            $table->foreignId('id_areas_cierre')
                ->constrained('areas_cierre', 'id_areas_cierre')
                ->cascadeOnDelete();
            $table->string('nombre', 200);
            $table->string('nombre_normalizado', 200)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alias_areas_cierre');
    }
};
