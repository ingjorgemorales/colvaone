<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nombres de responsables fusionados o reemplazados en Ajustes. La importación del Excel
        // los traduce al responsable o responsables de destino para no volver a crearlos.
        Schema::create('alias_responsables_cierre', function (Blueprint $table) {
            $table->id('id_alias_responsables_cierre');
            $table->foreignId('id_responsables_cierre')
                ->constrained('responsables_cierre', 'id_responsables_cierre')
                ->cascadeOnDelete();
            $table->string('nombre', 200);
            $table->string('nombre_normalizado', 200)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['nombre_normalizado', 'id_responsables_cierre'], 'alias_resp_cierre_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alias_responsables_cierre');
    }
};
