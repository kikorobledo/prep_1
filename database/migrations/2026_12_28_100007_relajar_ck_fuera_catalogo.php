<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Relax de ck_fuera_catalogo_coherente (Fase 3, pipeline de publicación).
 *
 * La constraint de Fase 1 exigía que un acta sin acta esperada permaneciera
 * en `esperada`/`fuera_catalogo`. El pipeline de publicación (Gate 3, CP-08)
 * requiere la transición `fuera_catalogo → publicada → empaquetada →
 * archivada`: las actas fuera de catálogo SE publican con tratamiento
 * separado (snapshot + corte) pero no suman a agregados.
 *
 * Se amplía el conjunto de estados permitidos sin acta esperada a los
 * estados post-publicación. Pendiente de cotejo con el DER oficial en el
 * Gate 3 (docs/DESVIACIONES_MYSQL.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE oltp_actas DROP CHECK ck_fuera_catalogo_coherente');

        DB::statement(<<<'SQL'
            ALTER TABLE oltp_actas ADD CONSTRAINT ck_fuera_catalogo_coherente
            CHECK (acta_esperada_id IS NOT NULL OR estado IN (
                'esperada', 'fuera_catalogo', 'publicada', 'empaquetada', 'archivada'
            ))
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE oltp_actas DROP CHECK ck_fuera_catalogo_coherente');

        DB::statement(<<<'SQL'
            ALTER TABLE oltp_actas ADD CONSTRAINT ck_fuera_catalogo_coherente
            CHECK (acta_esperada_id IS NOT NULL OR estado IN ('fuera_catalogo', 'esperada'))
            SQL);
    }
};
