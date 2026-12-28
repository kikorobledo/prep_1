<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Esquema `pub` — publicación: cortes, agregados, snapshots inmutables y
 * archivos Formato 18.5 (DER v0.1 §5).
 *
 * Regla de oro: el portal y la API pública leen EXCLUSIVAMENTE de estas tablas
 * (plan §3.2 / D-10). Nunca de oltp/cat de escritura.
 *
 * Adaptación MySQL (ver docs/DESVIACIONES_MYSQL.md): JSONB -> JSON,
 * NUMERIC -> DECIMAL, TIMESTAMPTZ -> TIMESTAMP (UTC).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pub_cortes_publicacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('election_id')->constrained('cat_elecciones');
            $table->unsignedInteger('numero_corte');
            $table->string('etiqueta', 20);                 // p. ej. '20270606_2200' (nomenclatura oficial 18.5)
            $table->timestamp('fecha_hora');
            $table->enum('estado', ['generando', 'publicado', 'cerrado'])->default('generando');
            $table->char('hash_paquete', 64)->nullable();
            $table->unique(['election_id', 'numero_corte']);
            $table->unique(['election_id', 'etiqueta']);
        });
        // Al menos 3 actualizaciones por hora (PTO); la última actualización y el
        // cierre se sujetan al acuerdo del Consejo General (plan §2.2).

        Schema::create('pub_resumenes_corte', function (Blueprint $table) {
            $table->foreignId('corte_id')->constrained('pub_cortes_publicacion')->cascadeOnDelete()->primary();
            $table->unsignedInteger('actas_esperadas');
            $table->unsignedInteger('actas_registradas');
            $table->unsignedInteger('actas_fuera_catalogo');
            $table->unsignedInteger('actas_capturadas');
            $table->decimal('porcentaje_capturadas', 6, 4);
            $table->unsignedInteger('actas_contabilizadas');
            $table->decimal('porcentaje_contabilizadas', 6, 4);
            $table->unsignedInteger('actas_no_contabilizadas');
            $table->unsignedBigInteger('lista_nominal_actas_contabilizadas');
            $table->unsignedBigInteger('total_votos_mr');
            $table->unsignedBigInteger('total_votos_rp')->default(0);
            $table->unsignedBigInteger('total_votos_c_cs');
            $table->unsignedBigInteger('total_votos_s_cs');
            $table->decimal('porcentaje_participacion', 6, 4);
        });
        // [ABIERTO-02/DB-02] MR y RP en columnas EXPLÍCITAS; C_CS/S_CS se derivan
        // para compatibilidad 18.5 (D-05).
        // [ABIERTO-03/H-06] Porcentajes con 4 decimales; TRUNCAMIENTO (no redondeo)
        // en el ETL de publicación.

        Schema::create('pub_actas_publicadas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('corte_id')->constrained('pub_cortes_publicacion');
            $table->foreignId('acta_id')->constrained('oltp_actas');
            $table->foreignId('election_id')->constrained('cat_elecciones');
            $table->json('datos_snapshot'); // fila del acta tal como se publicó (estructura 18.5)
            $table->char('hash_snapshot', 64);
            $table->char('imagen_hash', 64)->nullable();
            $table->unique(['corte_id', 'acta_id']);
            $table->index('corte_id', 'idx_pub_actas_corte');
            $table->index('acta_id', 'idx_pub_actas_acta');
            $table->index('election_id', 'idx_pub_actas_eleccion');
        });
        // INMUTABLE: publicado no se edita (PTO; CP-10). Cualquier corrección
        // posterior = nuevo corte. Trigger de bloqueo en 2026_12_28_100004.

        Schema::create('pub_resultados_agregados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('corte_id')->constrained('pub_cortes_publicacion');
            $table->foreignId('election_id')->constrained('cat_elecciones');
            $table->enum('nivel', ['entidad', 'distrito', 'municipio', 'seccion', 'casilla']);
            $table->foreignId('id_distrito')->nullable()->constrained('cat_distritos_locales');
            $table->foreignId('id_municipio')->nullable()->constrained('cat_municipios');
            $table->foreignId('opcion_id')->nullable()->constrained('cat_opciones_voto');
            // opcion_id NULL en filas de control (no_registradas, nulos, total) y en
            // MR/RP de diputaciones.
            $table->unsignedBigInteger('votos');
            $table->decimal('porcentaje', 7, 4)->nullable(); // [ABIERTO-03] truncado a 4 decimales en el ETL
            $table->unsignedInteger('actas_contabilizadas')->default(0);
            $table->unsignedSmallInteger('orden')->nullable();

            $table->index(['corte_id', 'election_id', 'nivel', 'id_distrito', 'id_municipio'], 'idx_resultados_corte');
            $table->index('opcion_id', 'idx_resultados_opcion');
        });
        // MR vs MR+RP en Diputaciones (CP-04): no duplicar votos; el resumen general
        // de entidad sí muestra MR+RP (criterio Morelos del LEEME).

        Schema::create('pub_archivos_publicados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('corte_id')->constrained('pub_cortes_publicacion');
            $table->foreignId('election_id')->constrained('cat_elecciones');
            $table->string('tipo', 40);          // csv_actas | csv_candidaturas | zip | leeme | catalogo_casillas
            $table->string('nombre_oficial', 200); // p. ej. 20270606_2200_PREP_GUB_MICH.zip
            $table->string('ruta', 500);
            $table->char('hash_sha256', 64);
            $table->unsignedBigInteger('tamano_bytes');
            $table->timestamp('fecha_publicacion')->useCurrent();
            $table->unique(['corte_id', 'nombre_oficial']);
            $table->index('corte_id', 'idx_archivos_corte');
        });
        // INMUTABLE. Zip global y por elección, LEEME.txt y catálogo de candidaturas
        // conforme al Formato 18.5 (CP-11). Trigger de bloqueo en 2026_12_28_100004.

        $this->createConstraints();
    }

    public function down(): void
    {
        Schema::dropIfExists('pub_archivos_publicados');
        Schema::dropIfExists('pub_resultados_agregados');
        Schema::dropIfExists('pub_actas_publicadas');
        Schema::dropIfExists('pub_resumenes_corte');
        Schema::dropIfExists('pub_cortes_publicacion');
    }

    private function createConstraints(): void
    {
        $shaCheck = fn (string $col): string => "REGEXP_LIKE({$col}, '^[0-9a-f]{64}$')";

        DB::statement('ALTER TABLE pub_cortes_publicacion ADD CONSTRAINT ck_corte_numero CHECK (numero_corte > 0)');
        DB::statement('ALTER TABLE pub_cortes_publicacion ADD CONSTRAINT ck_corte_hash CHECK (hash_paquete IS NULL OR '.$shaCheck('hash_paquete').')');

        // Resúmenes: contadores no negativos y porcentajes en [0, 100].
        DB::statement(<<<'SQL'
            ALTER TABLE pub_resumenes_corte ADD CONSTRAINT ck_resumen_rangos CHECK (
                actas_esperadas >= 0 AND actas_registradas >= 0 AND actas_fuera_catalogo >= 0
                AND actas_capturadas >= 0 AND porcentaje_capturadas BETWEEN 0 AND 100
                AND actas_contabilizadas >= 0 AND porcentaje_contabilizadas BETWEEN 0 AND 100
                AND actas_no_contabilizadas >= 0 AND lista_nominal_actas_contabilizadas >= 0
                AND total_votos_mr >= 0 AND total_votos_rp >= 0
                AND total_votos_c_cs >= 0 AND total_votos_s_cs >= 0
                AND porcentaje_participacion BETWEEN 0 AND 100
            )
            SQL);

        DB::statement('ALTER TABLE pub_actas_publicadas ADD CONSTRAINT ck_pub_acta_hash CHECK ('.$shaCheck('hash_snapshot').')');
        DB::statement('ALTER TABLE pub_actas_publicadas ADD CONSTRAINT ck_pub_acta_imagen_hash CHECK (imagen_hash IS NULL OR '.$shaCheck('imagen_hash').')');

        DB::statement('ALTER TABLE pub_resultados_agregados ADD CONSTRAINT ck_resultado_votos CHECK (votos >= 0)');

        DB::statement('ALTER TABLE pub_archivos_publicados ADD CONSTRAINT ck_archivo_hash CHECK ('.$shaCheck('hash_sha256').')');
        DB::statement('ALTER TABLE pub_archivos_publicados ADD CONSTRAINT ck_archivo_tamano CHECK (tamano_bytes > 0)');
    }
};
