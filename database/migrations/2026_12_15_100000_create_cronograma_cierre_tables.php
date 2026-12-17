<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Financiera → Cronograma Cierre.
 *
 * Un cronograma por año; cada actividad (fila del Excel) tiene sus responsables y
 * hasta 12 vencimientos (uno por período contable / columna mensual).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Equivale a la hoja "CRONOGRAMA {año}" del Excel.
        Schema::create('cronogramas_cierre', function (Blueprint $table) {
            $table->id('id_cronogramas_cierre');
            $table->unsignedSmallInteger('anio')->unique();
            $table->string('nombre', 150);
            $table->text('observaciones')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Catálogo de áreas (parametrizable en Ajustes).
        Schema::create('areas_cierre', function (Blueprint $table) {
            $table->id('id_areas_cierre');
            $table->string('nombre', 200);
            $table->string('nombre_normalizado', 200)->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Responsables: el Excel solo trae nombres, por eso se relacionan con un usuario o con correos.
        Schema::create('responsables_cierre', function (Blueprint $table) {
            $table->id('id_responsables_cierre');
            $table->string('nombre', 200);
            $table->string('nombre_normalizado', 200)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('correos', 1000)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Estados de los vencimientos (parametrizables).
        Schema::create('estados_cierre', function (Blueprint $table) {
            $table->id('id_estados_cierre');
            $table->string('clave', 50)->unique();
            $table->string('nombre', 100);
            $table->string('color', 7)->default('#64748b');
            // abierto: genera alertas · cerrado: la actividad se cumplió · calculado: lo asigna el sistema (Vencido).
            $table->string('tipo', 20)->default('abierto');
            $table->boolean('es_sistema')->default(false);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        // Campos del formulario de actividades (parametrizables).
        Schema::create('campos_cierre', function (Blueprint $table) {
            $table->id('id_campos_cierre');
            $table->string('clave', 60)->unique();
            $table->string('etiqueta', 120);
            $table->string('tipo', 20)->default('texto');
            $table->json('opciones')->nullable();
            $table->boolean('obligatorio')->default(false);
            $table->boolean('es_sistema')->default(false);
            $table->boolean('es_esencial')->default(false);
            $table->boolean('mostrar_en_tabla')->default(false);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        // Cada fila del Excel.
        Schema::create('actividades_cierre', function (Blueprint $table) {
            $table->id('id_actividades_cierre');
            $table->foreignId('id_cronogramas_cierre')
                ->constrained('cronogramas_cierre', 'id_cronogramas_cierre')
                ->cascadeOnDelete();
            $table->foreignId('id_areas_cierre')
                ->constrained('areas_cierre', 'id_areas_cierre')
                ->restrictOnDelete();
            $table->string('seccion', 150)->nullable();
            $table->text('concepto');
            $table->text('observaciones')->nullable();
            $table->json('campos_extra')->nullable();
            $table->unsignedInteger('orden')->default(0)->index();
            $table->boolean('requiere_revision')->default(false)->index();
            $table->string('nota_revision', 500)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('actividades_responsables_cierre', function (Blueprint $table) {
            $table->id('id_actividades_responsables_cierre');
            $table->foreignId('id_actividades_cierre')
                ->constrained('actividades_cierre', 'id_actividades_cierre')
                ->cascadeOnDelete();
            $table->foreignId('id_responsables_cierre')
                ->constrained('responsables_cierre', 'id_responsables_cierre')
                ->cascadeOnDelete();
            $table->unique(['id_actividades_cierre', 'id_responsables_cierre'], 'act_resp_cierre_unique');
        });

        // Una fila por actividad y período contable (mes de la columna del Excel).
        Schema::create('vencimientos_cierre', function (Blueprint $table) {
            $table->id('id_vencimientos_cierre');
            $table->foreignId('id_actividades_cierre')
                ->constrained('actividades_cierre', 'id_actividades_cierre')
                ->cascadeOnDelete();
            $table->unsignedTinyInteger('mes');
            // La fecha puede pertenecer a otro mes o año distinto al del período: nunca se ajusta automáticamente.
            $table->date('fecha_vencimiento')->nullable()->index();
            $table->boolean('no_aplica')->default(false);
            $table->foreignId('id_estados_cierre')
                ->constrained('estados_cierre', 'id_estados_cierre')
                ->restrictOnDelete();
            $table->boolean('es_calculada')->default(false);
            $table->string('formula_origen', 255)->nullable();
            $table->text('observaciones')->nullable();
            $table->boolean('requiere_revision')->default(false)->index();
            $table->string('nota_revision', 500)->nullable();
            // Fecha propuesta al copiar un año: no genera alertas hasta que se valide.
            $table->boolean('es_propuesta')->default(false);
            $table->dateTime('fecha_cumplimiento')->nullable();
            $table->foreignId('completado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['id_actividades_cierre', 'mes'], 'vencimientos_cierre_actividad_mes_unique');
        });

        // Alertas programadas y enviadas. La llave única evita correos duplicados para la misma fecha.
        Schema::create('alertas_cierre', function (Blueprint $table) {
            $table->id('id_alertas_cierre');
            $table->foreignId('id_vencimientos_cierre')
                ->constrained('vencimientos_cierre', 'id_vencimientos_cierre')
                ->cascadeOnDelete();
            $table->string('tipo', 20);
            $table->date('fecha_vencimiento');
            $table->date('fecha_programada')->index();
            $table->string('estado', 20)->index();
            $table->json('destinatarios')->nullable();
            $table->text('mensaje_error')->nullable();
            $table->unsignedTinyInteger('intentos')->default(0);
            $table->timestamp('enviado_at')->nullable();
            $table->timestamps();

            $table->unique(['id_vencimientos_cierre', 'tipo', 'fecha_vencimiento'], 'alertas_cierre_unica');
        });

        $now = now();

        DB::table('estados_cierre')->insert([
            ['clave' => 'pendiente', 'nombre' => 'Pendiente', 'color' => '#2563eb', 'tipo' => 'abierto', 'es_sistema' => true, 'orden' => 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['clave' => 'en_proceso', 'nombre' => 'En proceso', 'color' => '#7c3aed', 'tipo' => 'abierto', 'es_sistema' => false, 'orden' => 2, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['clave' => 'completado', 'nombre' => 'Completado', 'color' => '#16a34a', 'tipo' => 'cerrado', 'es_sistema' => true, 'orden' => 3, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['clave' => 'vencido', 'nombre' => 'Vencido', 'color' => '#dc2626', 'tipo' => 'calculado', 'es_sistema' => true, 'orden' => 4, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('campos_cierre')->insert([
            ['clave' => 'area', 'etiqueta' => 'Área', 'tipo' => 'seleccion', 'obligatorio' => true, 'es_sistema' => true, 'es_esencial' => true, 'mostrar_en_tabla' => true, 'orden' => 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['clave' => 'responsables', 'etiqueta' => 'Responsable', 'tipo' => 'seleccion', 'obligatorio' => true, 'es_sistema' => true, 'es_esencial' => true, 'mostrar_en_tabla' => true, 'orden' => 2, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['clave' => 'concepto', 'etiqueta' => 'Concepto', 'tipo' => 'texto_largo', 'obligatorio' => true, 'es_sistema' => true, 'es_esencial' => true, 'mostrar_en_tabla' => true, 'orden' => 3, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['clave' => 'meses', 'etiqueta' => 'Fechas de enero a diciembre', 'tipo' => 'fecha', 'obligatorio' => false, 'es_sistema' => true, 'es_esencial' => true, 'mostrar_en_tabla' => true, 'orden' => 4, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['clave' => 'seccion', 'etiqueta' => 'Sección', 'tipo' => 'texto', 'obligatorio' => false, 'es_sistema' => true, 'es_esencial' => false, 'mostrar_en_tabla' => true, 'orden' => 5, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['clave' => 'observaciones', 'etiqueta' => 'Observaciones', 'tipo' => 'texto_largo', 'obligatorio' => false, 'es_sistema' => true, 'es_esencial' => false, 'mostrar_en_tabla' => false, 'orden' => 6, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        // Tabla de una versión previa del módulo (configuración de alertas, hoy fija en código).
        Schema::dropIfExists('configuraciones_cierre');
        Schema::dropIfExists('alertas_cierre');
        Schema::dropIfExists('vencimientos_cierre');
        Schema::dropIfExists('actividades_responsables_cierre');
        Schema::dropIfExists('actividades_cierre');
        Schema::dropIfExists('campos_cierre');
        Schema::dropIfExists('estados_cierre');
        Schema::dropIfExists('responsables_cierre');
        Schema::dropIfExists('areas_cierre');
        Schema::dropIfExists('cronogramas_cierre');
    }
};
