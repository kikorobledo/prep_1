<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Complemento v0.1→dev (Fase 3): columna `tipo_control` en
 * pub_resultados_agregados para identificar las filas de control
 * (no_registradas / nulos / total) cuyo opcion_id es NULL según el DDL §5.
 *
 * El DDL v0.1 reserva opcion_id NULL para filas de control pero no define un
 * discriminador legible por máquina; se documenta como DESVIACIÓN DEV-04
 * (docs/DESVIACIONES_MYSQL.md) pendiente de ratificación en Gate 3.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pub_resultados_agregados', function (Blueprint $table) {
            $table->string('tipo_control', 20)->nullable()->after('opcion_id');
            // NULL en filas de opción; 'no_registradas' | 'nulos' | 'total' en
            // filas de control.
        });
    }

    public function down(): void
    {
        Schema::table('pub_resultados_agregados', function (Blueprint $table) {
            $table->dropColumn('tipo_control');
        });
    }
};
