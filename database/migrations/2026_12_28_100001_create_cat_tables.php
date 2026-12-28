<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Esquema `cat` — catálogos electorales y territoriales (DER v0.1 §2).
 *
 * Adaptación MySQL (ver docs/DESVIACIONES_MYSQL.md):
 *  - ENUM de PostgreSQL -> columnas ENUM nativas de MySQL.
 *  - UNIQUE NULLS NOT DISTINCT -> columnas generadas NOT NULL + índice único
 *    (cat_opciones_voto).
 *  - CHECK complejos -> SQL crudo al final (MySQL 8.4 los aplica).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cat_entidades', function (Blueprint $table) {
            $table->unsignedSmallInteger('id'); // ID_ENTIDAD del CSV (16 = Michoacán); ids explícitos, sin AUTO_INCREMENT
            $table->primary('id');
            $table->string('clave', 10)->unique(); // DDL v0.1 dice VARCHAR(2) pero su propia semilla usa 'MIC' (3); ver DESVIACIONES
            $table->string('nombre', 120);
            $table->string('abreviatura', 10);
        });

        Schema::create('cat_municipios', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('entidad_id');
            $table->foreign('entidad_id')->references('id')->on('cat_entidades');
            $table->unsignedSmallInteger('numero'); // ID_MUNICIPIO oficial (1..113 en Michoacán)
            $table->string('clave', 5)->nullable();
            $table->string('nombre', 120);
            $table->unique(['entidad_id', 'numero']);
            $table->unique(['entidad_id', 'id']);
        });
        // [ABIERTO-01] Cobertura CHERÁN (ID 24): el catálogo oficial debe cargarse
        // COMPLETO y validarse con v_cobertura_territorial antes de cualquier
        // publicación (H-02/DB-01).

        Schema::create('cat_distritos_locales', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('entidad_id');
            $table->foreign('entidad_id')->references('id')->on('cat_entidades');
            $table->unsignedSmallInteger('numero'); // ID_DISTRITO_LOCAL (1..24 en Michoacán)
            $table->string('nombre', 120);
            $table->unsignedBigInteger('cabecera_municipio_id')->nullable();
            $table->unique(['entidad_id', 'numero']);
        });

        Schema::create('cat_secciones', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('entidad_id');
            $table->foreign('entidad_id')->references('id')->on('cat_entidades');
            $table->foreignId('distrito_id')->nullable()->constrained('cat_distritos_locales');
            $table->foreignId('municipio_id')->nullable()->constrained('cat_municipios');
            $table->unsignedSmallInteger('numero');
            $table->unique(['entidad_id', 'numero']);
        });

        // FK agregada del distrito a su municipio cabecera (evita ciclo de creación).
        Schema::table('cat_distritos_locales', function (Blueprint $table) {
            $table->foreign('cabecera_municipio_id')->references('id')->on('cat_municipios');
        });

        Schema::create('cat_modalidades', function (Blueprint $table) {
            $table->enum('clave', ['ordinaria', 'anticipado', 'extranjero', 'preventiva'])->primary();
            $table->string('nombre', 60);
            $table->boolean('requiere_seccion')->default(true);
            $table->boolean('requiere_ubicacion')->default(true);
            $table->text('descripcion')->nullable();
        });
        // [ABIERTO-04/DB-04] Valores provisionales según LEEME/auditoría; la lista
        // oficial debe confirmarse con el RE/PTO.

        Schema::create('cat_tipos_casilla', function (Blueprint $table) {
            $table->enum('clave', ['B', 'C', 'E', 'S', 'M'])->primary();
            $table->string('nombre', 80);
        });
        // B=Básica · C=Contigua · E=Extraordinaria · S=Especial · M=Mesa de escrutinio [DB-04]

        Schema::create('cat_tipos_acta', function (Blueprint $table) {
            $table->enum('clave', ['MR', 'RP'])->primary();
            $table->string('nombre', 80);
        });

        Schema::create('cat_elecciones', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 20)->unique(); // GUB | DIP_LOC | AYUN
            $table->string('nombre', 120);
            $table->string('cargo', 80);
            $table->boolean('incluye_rp')->default(false); // solo Diputaciones locales
            $table->date('fecha_jornada')->nullable();
            $table->boolean('activa')->default(true);
        });

        Schema::create('cat_casillas', function (Blueprint $table) {
            $table->id();
            $table->string('clave_casilla', 20)->unique(); // p. ej. 160001B0100
            $table->unsignedSmallInteger('entidad_id');
            $table->foreign('entidad_id')->references('id')->on('cat_entidades');
            $table->foreignId('distrito_id')->nullable()->constrained('cat_distritos_locales');
            $table->foreignId('municipio_id')->nullable()->constrained('cat_municipios');
            $table->foreignId('seccion_id')->nullable()->constrained('cat_secciones'); // NULL en mesas sin sección [DB-04]
            $table->unsignedSmallInteger('id_casilla');
            $table->enum('tipo_casilla', ['B', 'C', 'E', 'S', 'M']);
            $table->unsignedSmallInteger('ext_contigua')->nullable();
            $table->enum('ubicacion', ['urbana', 'no_urabana'])->nullable(); // NULL en mesas sin sección
            $table->unsignedInteger('lista_nominal');
            $table->enum('modalidad', ['ordinaria', 'anticipado', 'extranjero', 'preventiva'])->default('ordinaria'); // [ABIERTO-07] D-02
            $table->string('estatus', 20)->default('activa');
        });
        // El catálogo territorial de casillas es el mismo para GUB/DIP_LOC/AYUN
        // (D-01): las casillas NO dependen de la elección; la elección entra por
        // cat_actas_esperadas.

        Schema::create('cat_partidos', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 10)->unique(); // PAN, PRI, PT, PVEM, PMC, MORENA, PRDM, PAZ, SOMOS
            $table->string('nombre', 160);
            $table->string('abreviatura', 20)->nullable();
        });

        Schema::create('cat_opciones_voto', function (Blueprint $table) {
            $table->id();
            $table->foreignId('election_id')->constrained('cat_elecciones');
            $table->unsignedInteger('id_candidatura'); // ID_CANDIDATURA del CSV de candidaturas
            $table->enum('tipo', ['partido', 'coalicion', 'comun', 'independiente']);
            $table->enum('nivel', ['entidad', 'distrito', 'municipio', 'seccion', 'casilla']);
            $table->foreignId('id_distrito')->nullable()->constrained('cat_distritos_locales');
            $table->foreignId('id_municipio')->nullable()->constrained('cat_municipios');
            $table->string('nombre', 200);
        });
        // NO_REGISTRADAS y NULOS no son opciones: son campos fijos del acta (D-12).
        // UNIQUE NULLS NOT DISTINCT (PostgreSQL) se resuelve con columnas generadas
        // más abajo (MySQL no lo soporta de forma nativa).

        Schema::create('cat_opcion_partidos', function (Blueprint $table) {
            $table->foreignId('opcion_id')->constrained('cat_opciones_voto')->cascadeOnDelete();
            $table->foreignId('partido_id')->constrained('cat_partidos');
            $table->unsignedSmallInteger('orden')->default(1);
            $table->primary(['opcion_id', 'partido_id']);
        });

        Schema::create('cat_actas_esperadas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('election_id')->constrained('cat_elecciones');
            $table->foreignId('casilla_id')->constrained('cat_casillas');
            $table->enum('tipo_acta', ['MR', 'RP']); // en Diputaciones, una fila por tipo
            $table->unique(['election_id', 'casilla_id', 'tipo_acta']);
        });

        Schema::create('cat_mapeo_estados_exportacion', function (Blueprint $table) {
            $table->enum('estado_interno', [
                'esperada', 'acopiada', 'digitalizada',
                'capturada_1', 'capturada_2', 'capturada_3',
                'verificada', 'en_validacion',
                'contabilizada', 'no_contabilizada', 'fuera_catalogo', 'inconsistencia',
                'publicada', 'empaquetada', 'archivada',
            ])->primary();
            $table->string('valor_csv', 30); // [ABIERTO-04] confirmar con Formato 18.5 oficial
            $table->boolean('visible_publicamente')->default(true);
        });

        $this->createConstraints();
    }

    public function down(): void
    {
        Schema::dropIfExists('cat_mapeo_estados_exportacion');
        Schema::dropIfExists('cat_actas_esperadas');
        Schema::dropIfExists('cat_opcion_partidos');
        Schema::dropIfExists('cat_opciones_voto');
        Schema::dropIfExists('cat_partidos');
        Schema::dropIfExists('cat_casillas');
        Schema::dropIfExists('cat_elecciones');
        Schema::dropIfExists('cat_tipos_acta');
        Schema::dropIfExists('cat_tipos_casilla');
        Schema::dropIfExists('cat_modalidades');
        Schema::table('cat_distritos_locales', function (Blueprint $table) {
            $table->dropForeign(['cabecera_municipio_id']);
        });
        Schema::dropIfExists('cat_secciones');
        Schema::dropIfExists('cat_distritos_locales');
        Schema::dropIfExists('cat_municipios');
        Schema::dropIfExists('cat_entidades');
    }

    /**
     * CHECK constraints y unicidad con NULLs distintos (SQL crudo, MySQL 8.4).
     */
    private function createConstraints(): void
    {
        DB::statement('ALTER TABLE cat_entidades ADD CONSTRAINT ck_entidad_id CHECK (id > 0)');
        DB::statement('ALTER TABLE cat_municipios ADD CONSTRAINT ck_municipio_numero CHECK (numero BETWEEN 1 AND 999)');
        DB::statement('ALTER TABLE cat_distritos_locales ADD CONSTRAINT ck_distrito_numero CHECK (numero > 0)');
        DB::statement('ALTER TABLE cat_secciones ADD CONSTRAINT ck_seccion_numero CHECK (numero > 0)');
        DB::statement('ALTER TABLE cat_casillas ADD CONSTRAINT ck_casilla_id CHECK (id_casilla > 0)');
        DB::statement('ALTER TABLE cat_casillas ADD CONSTRAINT ck_casilla_lista CHECK (lista_nominal >= 0)');
        DB::statement('ALTER TABLE cat_casillas ADD CONSTRAINT ck_ext_contigua CHECK (ext_contigua IS NULL OR ext_contigua > 0)');
        DB::statement("ALTER TABLE cat_casillas ADD CONSTRAINT ck_mesa_sin_seccion CHECK (tipo_casilla <> 'M' OR seccion_id IS NULL)");
        DB::statement("ALTER TABLE cat_casillas ADD CONSTRAINT ck_mesa_sin_ubicacion CHECK (tipo_casilla <> 'M' OR ubicacion IS NULL)");
        DB::statement("ALTER TABLE cat_casillas ADD CONSTRAINT ck_contigua_con_ext CHECK (tipo_casilla <> 'C' OR ext_contigua IS NOT NULL)");

        // ck_nivel_opinion: coherencia nivel ↔ id_distrito/id_municipio.
        DB::statement(<<<'SQL'
            ALTER TABLE cat_opciones_voto ADD CONSTRAINT ck_nivel_opinion CHECK (
                (nivel = 'entidad'   AND id_distrito IS NULL AND id_municipio IS NULL) OR
                (nivel = 'distrito'  AND id_distrito IS NOT NULL AND id_municipio IS NULL) OR
                (nivel = 'municipio' AND id_distrito IS NULL AND id_municipio IS NOT NULL)
            )
            SQL);

        // UNIQUE NULLS NOT DISTINCT (election_id, id_candidatura, id_distrito, id_municipio):
        // MySQL no lo soporta; se materializa con columnas generadas NOT NULL.
        DB::statement('ALTER TABLE cat_opciones_voto ADD COLUMN id_distrito_nn BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(id_distrito, 0)) STORED');
        DB::statement('ALTER TABLE cat_opciones_voto ADD COLUMN id_municipio_nn BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(id_municipio, 0)) STORED');
        DB::statement('ALTER TABLE cat_opciones_voto ADD UNIQUE KEY uq_opciones_voto_universo (election_id, id_candidatura, id_distrito_nn, id_municipio_nn)');
    }
};
