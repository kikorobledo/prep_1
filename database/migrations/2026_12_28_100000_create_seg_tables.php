<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Esquema `seg` — seguridad y auditoría de sistema (DER v0.1 §3).
 *
 * Adaptación MySQL (ver docs/DESVIACIONES_MYSQL.md):
 *  - Esquemas PostgreSQL -> prefijos de tabla (`seg_`).
 *  - JSONB -> JSON.
 *  - TIMESTAMPTZ -> TIMESTAMP (UTC).
 *  - INET -> VARCHAR(45).
 *  - `seg.usuarios` del DDL no incluye credenciales; se implementa como perfil
 *    operativo 1:1 sobre la tabla `users` de Laravel (núcleo de autenticación
 *    Fortify). El dominio (capturas, validaciones, etc.) referencia
 *    `seg_usuarios.id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seg_usuarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('username', 60)->unique();
            $table->string('nombre_completo', 200);
            $table->string('email', 200)->nullable();
            $table->boolean('mfa_habilitado')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('seg_roles', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 40)->unique();
            $table->string('nombre', 120);
        });

        Schema::create('seg_permisos', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 80)->unique();
            $table->text('descripcion')->nullable();
        });

        Schema::create('seg_rol_permiso', function (Blueprint $table) {
            $table->foreignId('rol_id')->constrained('seg_roles')->cascadeOnDelete();
            $table->foreignId('permiso_id')->constrained('seg_permisos')->cascadeOnDelete();
            $table->primary(['rol_id', 'permiso_id']);
        });

        Schema::create('seg_usuario_rol', function (Blueprint $table) {
            $table->foreignId('usuario_id')->constrained('seg_usuarios')->cascadeOnDelete();
            $table->foreignId('rol_id')->constrained('seg_roles')->cascadeOnDelete();
            $table->primary(['usuario_id', 'rol_id']);
        });
        // Separación de funciones (plan §7): quien captura no valida; quien valida
        // no publica sin autorización de coordinación. Se aplica por rol y se
        // refuerza en la capa de aplicación (policies).

        Schema::create('seg_sesiones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('seg_usuarios');
            $table->string('jti', 64)->unique();
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('creada_en')->useCurrent();
            $table->timestamp('expira_en');
            $table->timestamp('revocada_en')->nullable();

            $table->index('usuario_id');
            $table->index('expira_en');
        });

        Schema::create('seg_auditoria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->nullable()->constrained('seg_usuarios');
            $table->string('accion', 40);
            $table->string('esquema_tabla', 60)->nullable();
            $table->unsignedBigInteger('registro_id')->nullable();
            $table->json('datos_antes')->nullable();
            $table->json('datos_despues')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('fecha_hora')->useCurrent();

            $table->index(['usuario_id', 'fecha_hora'], 'idx_auditoria_usuario_fecha');
            $table->index(['esquema_tabla', 'registro_id'], 'idx_auditoria_registro');
        });
        // INMUTABLE: el trigger de bloqueo se crea en
        // 2026_12_28_100004_create_constraints_triggers_views.
        // Distinguida de oltp_eventos_trazabilidad: esta audita el sistema;
        // la otra certifica la cadena de custodia electoral.
    }

    public function down(): void
    {
        Schema::dropIfExists('seg_auditoria');
        Schema::dropIfExists('seg_sesiones');
        Schema::dropIfExists('seg_usuario_rol');
        Schema::dropIfExists('seg_rol_permiso');
        Schema::dropIfExists('seg_permisos');
        Schema::dropIfExists('seg_roles');
        Schema::dropIfExists('seg_usuarios');
    }
};
