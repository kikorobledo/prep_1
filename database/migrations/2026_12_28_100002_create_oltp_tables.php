<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Esquema `oltp` — núcleo transaccional: actas, capturas, validaciones,
 * trazabilidad (DER v0.1 §4).
 *
 * Adaptación MySQL (ver docs/DESVIACIONES_MYSQL.md):
 *  - JSONB -> JSON; TIMESTAMPTZ -> TIMESTAMP (UTC).
 *  - CHECK con regex SHA-256 -> REGEXP_LIKE (MySQL 8.4).
 *  - Triggers de ceguedad/RP-solo-especiales: ver migración
 *    2026_12_28_100004 y la capa de aplicación (AsignacionService).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oltp_actas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('election_id')->constrained('cat_elecciones');
            // NULL => acta FUERA DE CATÁLOGO: se registra, se captura y se publica
            // con tratamiento separado, y NO forma parte de actas esperadas
            // (plan §2.2, CP-08; D-03).
            $table->foreignId('acta_esperada_id')->nullable()->constrained('cat_actas_esperadas');
            // NULL solo en actas fuera de catálogo cuya unidad no existe en el catálogo oficial.
            $table->foreignId('casilla_id')->nullable()->constrained('cat_casillas');
            $table->json('ubicacion_descriptiva')->nullable(); // ubicación capturada manualmente (fuera de catálogo)
            $table->enum('tipo_acta', ['MR', 'RP']);
            $table->string('clave_acta', 40)->unique(); // CLAVE_ACTA: elección + tipo de acta + unidad (LEEME)
            $table->enum('estado', [
                'esperada', 'acopiada', 'digitalizada',
                'capturada_1', 'capturada_2', 'capturada_3',
                'verificada', 'en_validacion',
                'contabilizada', 'no_contabilizada', 'fuera_catalogo', 'inconsistencia',
                'publicada', 'empaquetada', 'archivada',
            ])->default('esperada');
            $table->enum('origen', ['CATD', 'Casilla', 'PREP_Casilla'])->nullable();
            $table->timestamp('fecha_acopio')->nullable(); // fecha/hora 24h de recepción en CATD (PTO)
            $table->text('observaciones')->nullable();     // p. ej. "Excede lista nominal", "Todos ilegibles y/o sin dato"
            $table->boolean('contabilizada')->nullable();  // NULL hasta validación; alimenta CONTABILIZADA del 18.5
            $table->enum('motivo_no_contabilizacion', ['excede_lista_nominal', 'todos_ilegibles_sin_dato', 'otro'])->nullable();
            $table->enum('cotejada', ['SI', 'NO'])->nullable(); // COTEJADA: SÍ/NO/NULL
            $table->timestamp('fecha_publicacion')->nullable();
            $table->timestamps();

            $table->index(['election_id', 'estado'], 'idx_actas_eleccion_estado');
            $table->index('casilla_id', 'idx_actas_casilla');
            $table->index('acta_esperada_id', 'idx_actas_esperada');
        });

        Schema::create('oltp_actas_imagenes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('acta_id')->constrained('oltp_actas');
            $table->string('objeto_ruta', 500); // ruta S3/MinIO o almacenamiento institucional
            $table->char('hash_sha256', 64);
            // [DB-05] hash SHA-256 POR IMAGEN REAL (en el prototipo todas las imágenes
            // de una elección compartían un único hash; en producción cada acta debe
            // tener el suyo).
            $table->string('mime', 50)->default('image/png');
            $table->unsignedBigInteger('tamano_bytes');
            $table->integer('ancho_px')->nullable();
            $table->integer('alto_px')->nullable();
            $table->unsignedTinyInteger('calidad')->nullable();
            $table->integer('version')->default(1);
            $table->boolean('es_principal')->default(false);
            $table->enum('origen', ['CATD', 'Casilla', 'PREP_Casilla'])->default('CATD');
            $table->timestamp('fecha_digitalizacion')->useCurrent();

            $table->unique(['acta_id', 'version']);
            $table->index('acta_id', 'idx_imagenes_acta');
        });

        Schema::create('oltp_capturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('acta_id')->constrained('oltp_actas');
            $table->foreignId('usuario_id')->constrained('seg_usuarios');
            $table->unsignedTinyInteger('intento'); // 1, 2 o 3 (PTO)
            $table->boolean('ciega');               // intentos 2 y 3 siempre ciegas (PTO)
            $table->json('datos');                  // votos normalizados: {"votos":{opcion_id:n,…},"letra":{…},"numero":{…}}
            $table->text('observaciones')->nullable();
            $table->string('estado', 20)->default('en_proceso');
            $table->timestamp('fecha_hora')->useCurrent();

            $table->unique(['acta_id', 'intento']);
            $table->index('acta_id', 'idx_capturas_acta');
        });

        Schema::create('oltp_comparaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('acta_id')->constrained('oltp_actas');
            $table->foreignId('captura_a_id')->constrained('oltp_capturas');
            $table->foreignId('captura_b_id')->constrained('oltp_capturas');
            $table->enum('resultado', ['iguales', 'diferentes']);
            $table->json('detalles')->nullable(); // campos que difieren (trazabilidad y validación)
            $table->timestamp('fecha_hora')->useCurrent();

            $table->index('acta_id', 'idx_comparaciones_acta');
        });
        // Regla PTO: 1ª y 2ª capturas → si coinciden, concluye; si no, 3ª captura
        // (ciega); 2ª vs 3ª → si coinciden, concluye; si no, pasa a Validación.

        Schema::create('oltp_validaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('acta_id')->constrained('oltp_actas');
            $table->foreignId('validador_id')->constrained('seg_usuarios');
            $table->foreignId('coordinador_autorizacion_id')->nullable()->constrained('seg_usuarios'); // autorización excepcional (plan §2.1)
            $table->string('tipificacion', 60); // excede_lista_nominal, todos_ilegibles_sin_dato, divergencia_letra_numero, fuera_catalogo, otra
            $table->string('decision', 30);     // contabilizada | no_contabilizada
            $table->text('resolucion')->nullable();
            $table->timestamp('fecha_hora')->useCurrent();

            $table->index('acta_id', 'idx_validaciones_acta');
        });

        Schema::create('oltp_incidencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('acta_id')->nullable()->constrained('oltp_actas');
            $table->enum('tipo', [
                'paquete_no_entregado', 'casilla_no_instalada', 'paquete_sin_bolsa_o_sobre',
                'divergencia_letra_numero', 'cantidad_solo_letra', 'cantidad_solo_numero',
                'imagen_danada', 'otra',
            ]);
            $table->text('descripcion');
            $table->string('evidencia_ruta', 500)->nullable();
            $table->string('estado', 20)->default('abierta'); // abierta | en_proceso | resuelta
            $table->foreignId('reportado_por')->nullable()->constrained('seg_usuarios');
            $table->foreignId('resuelta_por')->nullable()->constrained('seg_usuarios');
            $table->timestamp('fecha_reporte')->useCurrent();
            $table->timestamp('fecha_resolucion')->nullable();

            $table->index('estado', 'idx_incidencias_estado');
            $table->index('acta_id', 'idx_incidencias_acta');
        });

        Schema::create('oltp_eventos_trazabilidad', function (Blueprint $table) {
            $table->id();
            $table->foreignId('acta_id')->nullable()->constrained('oltp_actas');
            $table->foreignId('imagen_id')->nullable()->constrained('oltp_actas_imagenes');
            $table->enum('evento', [
                'recepcion_catd', 'movimiento_catd', 'digitalizacion', 'acopio',
                'captura_1', 'captura_2', 'captura_3',
                'verificacion_automatica', 'validacion', 'autorizacion_coordinador',
                'publicacion', 'empaquetado', 'archivo',
            ]);
            $table->string('actor_tipo', 20); // usuario | sistema
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('fecha_hora')->useCurrent();
            $table->json('detalle');
            $table->char('hash_evento', 64)->nullable();
            // Encadenamiento opcional de hashes para custodia reforzada (DB-05/plan §7).

            $table->index(['acta_id', 'fecha_hora'], 'idx_traza_acta_fecha');
            $table->index('evento', 'idx_traza_evento');
        });
        // INMUTABLE (append-only). Sustituye bitácoras separadas:
        //   bitacora_acopio   => evento IN ('recepcion_catd','acopio','digitalizacion')
        //   movimientos_catd  => evento = 'movimiento_catd'
        //   empaquetado       => evento IN ('empaquetado','archivo')
        // El trigger de bloqueo se crea en 2026_12_28_100004.

        $this->createConstraints();
    }

    public function down(): void
    {
        Schema::dropIfExists('oltp_eventos_trazabilidad');
        Schema::dropIfExists('oltp_incidencias');
        Schema::dropIfExists('oltp_validaciones');
        Schema::dropIfExists('oltp_comparaciones');
        Schema::dropIfExists('oltp_capturas');
        Schema::dropIfExists('oltp_actas_imagenes');
        Schema::dropIfExists('oltp_actas');
    }

    private function createConstraints(): void
    {
        // ck_motivo_requerido_si_no_contabilizada: contabilizada FALSE exige motivo.
        // (contabilizada NULL hasta validación => satisfecho; <=> es igualdad NULL-safe.)
        DB::statement(<<<'SQL'
            ALTER TABLE oltp_actas ADD CONSTRAINT ck_motivo_requerido_si_no_contabilizada
            CHECK (NOT (contabilizada <=> FALSE) OR motivo_no_contabilizacion IS NOT NULL)
            SQL);

        // ck_fuera_catalogo_coherente: sin acta esperada solo en fuera_catálogo/esperada.
        DB::statement(<<<'SQL'
            ALTER TABLE oltp_actas ADD CONSTRAINT ck_fuera_catalogo_coherente
            CHECK (acta_esperada_id IS NOT NULL OR estado IN ('fuera_catalogo', 'esperada'))
            SQL);

        // Integridad SHA-256 (hex minúsculas, 64 caracteres).
        $shaCheck = fn (string $col): string => "REGEXP_LIKE({$col}, '^[0-9a-f]{64}$')";
        DB::statement('ALTER TABLE oltp_actas_imagenes ADD CONSTRAINT ck_imagen_hash CHECK ('.$shaCheck('hash_sha256').')');
        DB::statement('ALTER TABLE oltp_actas_imagenes ADD CONSTRAINT ck_imagen_tamano CHECK (tamano_bytes > 0)');
        DB::statement('ALTER TABLE oltp_actas_imagenes ADD CONSTRAINT ck_imagen_calidad CHECK (calidad IS NULL OR calidad BETWEEN 1 AND 5)');
        DB::statement('ALTER TABLE oltp_eventos_trazabilidad ADD CONSTRAINT ck_traza_hash CHECK (hash_evento IS NULL OR '.$shaCheck('hash_evento').')');

        // Estados con listas cerradas (refuerzo; el ENUM ya las acota).
        DB::statement('ALTER TABLE oltp_capturas ADD CONSTRAINT ck_captura_intento CHECK (intento BETWEEN 1 AND 3)');
        DB::statement("ALTER TABLE oltp_capturas ADD CONSTRAINT ck_captura_estado CHECK (estado IN ('en_proceso','enviada','comparada','anulada'))");
        DB::statement("ALTER TABLE oltp_validaciones ADD CONSTRAINT ck_validacion_decision CHECK (decision IN ('contabilizada','no_contabilizada'))");
        DB::statement("ALTER TABLE oltp_incidencias ADD CONSTRAINT ck_incidencia_estado CHECK (estado IN ('abierta','en_proceso','resuelta'))");
        DB::statement("ALTER TABLE oltp_eventos_trazabilidad ADD CONSTRAINT ck_traza_actor CHECK (actor_tipo IN ('usuario','sistema'))");
    }
};
