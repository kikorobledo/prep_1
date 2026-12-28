<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Corrección de precisión (Fase 3): los porcentajes del resumen 18.5 deben
 * admitir 100.0000 (100% de actas capturadas/contabilizadas es un valor
 * legítimo y la constraint ck_resumen_coherente los permite en [0, 100]).
 *
 * El DDL de Fase 1 los definió DECIMAL(6,4) (máximo 99.9999) — desajuste
 * entre precisión y constraint, detectado por los tests de corte. Se alinea
 * a DECIMAL(7,4), la misma precisión que pub_resultados_agregados.porcentaje.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pub_resumenes_corte', function (Blueprint $table) {
            $table->decimal('porcentaje_capturadas', 7, 4)->change();
            $table->decimal('porcentaje_contabilizadas', 7, 4)->change();
            $table->decimal('porcentaje_participacion', 7, 4)->change();
        });
    }

    public function down(): void
    {
        Schema::table('pub_resumenes_corte', function (Blueprint $table) {
            $table->decimal('porcentaje_capturadas', 6, 4)->change();
            $table->decimal('porcentaje_contabilizadas', 6, 4)->change();
            $table->decimal('porcentaje_participacion', 6, 4)->change();
        });
    }
};
