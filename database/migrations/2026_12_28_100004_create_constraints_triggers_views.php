<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Triggers y vistas de control (DER v0.1 §6–7) adaptados a MySQL 8.4.
 *
 * 1. Inmutabilidad (append-only) de tablas de auditoría/trazabilidad/publicación:
 *    RD-006, RD-071, D-07, CP-10. UPDATE/DELETE sobre ellas => error 45000.
 * 2. Regla "RP solo en casillas especiales" (PTO/LEEME) en cat_actas_esperadas
 *    y oltp_actas.
 * 3. Reglas de captura redundante (ceguedad + capturista distinto por intento)
 *    en oltp_capturas — refuerzo de BD; la asignación la aplica AsignacionService.
 * 4. Vistas de control de cobertura territorial (H-02/DB-01: gate previo a
 *    publicación) y candidateas al siguiente corte.
 *
 * Nota MySQL: el trigger `updated_at` de oltp_actas se omite (Eloquent
 * timestamps); ver docs/DESVIACIONES_MYSQL.md.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const INMUTABLES = [
        'seg_auditoria',
        'oltp_eventos_trazabilidad',
        'pub_actas_publicadas',
        'pub_archivos_publicados',
    ];

    /** @var list<string> */
    private const VISTAS = [
        'v_municipios_sin_casillas',
        'v_cobertura_territorial',
        'v_actas_por_publicar',
        'v_actas_fuera_catalogo_view',
    ];

    public function up(): void
    {
        $this->createInmutabilidad();
        $this->createRpSoloEspeciales();
        $this->createReglasCaptura();
        $this->createVistas();
    }

    public function down(): void
    {
        foreach (self::VISTAS as $vista) {
            DB::statement("DROP VIEW IF EXISTS {$vista}");
        }

        foreach (self::INMUTABLES as $tabla) {
            DB::statement("DROP TRIGGER IF EXISTS {$tabla}_no_update");
            DB::statement("DROP TRIGGER IF EXISTS {$tabla}_no_delete");
        }

        DB::statement('DROP TRIGGER IF EXISTS cat_actas_esperadas_rp_solo_especiales_i');
        DB::statement('DROP TRIGGER IF EXISTS cat_actas_esperadas_rp_solo_especiales_u');
        DB::statement('DROP TRIGGER IF EXISTS oltp_actas_rp_solo_especiales_i');
        DB::statement('DROP TRIGGER IF EXISTS oltp_actas_rp_solo_especiales_u');
        DB::statement('DROP TRIGGER IF EXISTS oltp_capturas_reglas_i');
        DB::statement('DROP TRIGGER IF EXISTS oltp_capturas_reglas_u');
    }

    private function createInmutabilidad(): void
    {
        foreach (self::INMUTABLES as $tabla) {
            DB::statement(
                "CREATE TRIGGER {$tabla}_no_update BEFORE UPDATE ON {$tabla} FOR EACH ROW ".
                "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabla} es inmutable: no admite UPDATE (política de solo agregación)'"
            );
            DB::statement(
                "CREATE TRIGGER {$tabla}_no_delete BEFORE DELETE ON {$tabla} FOR EACH ROW ".
                "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabla} es inmutable: no admite DELETE (política de solo agregación)'"
            );
        }
    }

    private function createRpSoloEspeciales(): void
    {
        // Tipo de acta RP solo procede en casillas especiales (casilla tipo 'S').
        // casilla_id NULL (acta fuera de catálogo) se valida en el flujo de validación.
        $cuerpo = <<<'SQL'
            IF NEW.casilla_id IS NOT NULL AND NEW.tipo_acta = 'RP' THEN
                IF (SELECT c.tipo_casilla FROM cat_casillas c WHERE c.id = NEW.casilla_id) <> 'S' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tipo de acta RP solo procede en casillas especiales';
                END IF;
            END IF;
            SQL;

        DB::unprepared(
            "CREATE TRIGGER cat_actas_esperadas_rp_solo_especiales_i BEFORE INSERT ON cat_actas_esperadas FOR EACH ROW BEGIN {$cuerpo} END"
        );
        DB::unprepared(
            "CREATE TRIGGER cat_actas_esperadas_rp_solo_especiales_u BEFORE UPDATE ON cat_actas_esperadas FOR EACH ROW BEGIN {$cuerpo} END"
        );
        DB::unprepared(
            "CREATE TRIGGER oltp_actas_rp_solo_especiales_i BEFORE INSERT ON oltp_actas FOR EACH ROW BEGIN {$cuerpo} END"
        );
        DB::unprepared(
            "CREATE TRIGGER oltp_actas_rp_solo_especiales_u BEFORE UPDATE ON oltp_actas FOR EACH ROW BEGIN {$cuerpo} END"
        );
    }

    private function createReglasCaptura(): void
    {
        // Reglas PTO de captura redundante:
        //  - intentos 2 y 3 siempre son ciegas (ciega = TRUE);
        //  - el capturista de un intento no puede repetir el intento anterior.
        $cuerpo = <<<'SQL'
            IF NEW.intento >= 2 AND NEW.ciega IS NOT TRUE THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La captura 2 o 3 debe ser ciega (sin acceso a capturas previas)';
            END IF;
            IF NEW.intento >= 2 THEN
                IF EXISTS (
                    SELECT 1 FROM oltp_capturas c
                    WHERE c.acta_id = NEW.acta_id
                      AND c.intento = NEW.intento - 1
                      AND c.usuario_id = NEW.usuario_id
                ) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El capturista del intento no puede repetir el intento anterior (ceguedad PTO)';
                END IF;
            END IF;
            SQL;

        DB::unprepared(
            "CREATE TRIGGER oltp_capturas_reglas_i BEFORE INSERT ON oltp_capturas FOR EACH ROW BEGIN {$cuerpo} END"
        );
        DB::unprepared(
            "CREATE TRIGGER oltp_capturas_reglas_u BEFORE UPDATE ON oltp_capturas FOR EACH ROW BEGIN {$cuerpo} END"
        );
    }

    private function createVistas(): void
    {
        // [ABIERTO-01] Debe devolver conjunto vacío (o estar justificado
        // institucionalmente) antes de cada publicación: previene repetir el
        // hallazgo CHERÁN (H-02/DB-01).
        DB::statement('DROP VIEW IF EXISTS v_municipios_sin_casillas');
        DB::unprepared(<<<'SQL'
            CREATE VIEW v_municipios_sin_casillas AS
            SELECT m.id, m.entidad_id, m.numero AS id_municipio, m.nombre
            FROM cat_municipios m
            WHERE NOT EXISTS (SELECT 1 FROM cat_casillas c WHERE c.municipio_id = m.id)
            SQL);

        DB::statement('DROP VIEW IF EXISTS v_cobertura_territorial');
        DB::unprepared(<<<'SQL'
            CREATE VIEW v_cobertura_territorial AS
            SELECT
                m.entidad_id,
                m.numero AS id_municipio,
                m.nombre,
                (SELECT count(*) FROM cat_casillas c WHERE c.municipio_id = m.id) AS casillas,
                (SELECT count(*) FROM cat_actas_esperadas ae JOIN cat_casillas c2 ON c2.id = ae.casilla_id WHERE c2.municipio_id = m.id) AS actas_esperadas
            FROM cat_municipios m
            SQL);

        // Candidateas al siguiente corte (captura y verificación concluidas).
        DB::statement('DROP VIEW IF EXISTS v_actas_por_publicar');
        DB::unprepared(<<<'SQL'
            CREATE VIEW v_actas_por_publicar AS
            SELECT a.*
            FROM oltp_actas a
            WHERE a.estado IN ('contabilizada', 'no_contabilizada', 'fuera_catalogo')
              AND a.fecha_publicacion IS NULL
            SQL);

        DB::statement('DROP VIEW IF EXISTS v_actas_fuera_catalogo_view');
        DB::unprepared(<<<'SQL'
            CREATE VIEW v_actas_fuera_catalogo_view AS
            SELECT a.id, a.clave_acta, a.election_id, a.estado, a.ubicacion_descriptiva, a.created_at
            FROM oltp_actas a
            WHERE a.acta_esperada_id IS NULL
            SQL);
    }
};
