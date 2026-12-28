<?php

namespace Database\Seeders;

use App\Modules\Identidad\Models\Permiso;
use App\Modules\Identidad\Models\Rol;
use Illuminate\Database\Seeder;

/**
 * Roles y permisos del sistema (DDL v0.1 §8 + plan §7).
 *
 * Separación de funciones (RD-005/RD-068): quien captura no valida; quien
 * valida no publica sin autorización de coordinación. Los permisos se aplican
 * por policy/gate en la capa de aplicación.
 */
class RolesPermisosSeeder extends Seeder
{
    public function run(): void
    {
        $permisos = [
            'catalogos.consultar' => 'Consulta de catálogos electorales y territoriales.',
            'catalogos.gestionar' => 'Alta, edición e importación de catálogos.',
            'acopio.ejecutar' => 'Recepción/acopio de actas en CATD y digitalización (alta de imágenes).',
            'actas.consultar' => 'Consulta de actas y su ciclo de vida.',
            'captura.ejecutar' => 'Ejecución de capturas (intentos 1..3).',
            'verificacion.ejecutar' => 'Verificación de correspondencia datos/imagen.',
            'validacion.ejecutar' => 'Resolución de discrepancias y tipificación.',
            'validacion.autorizar' => 'Autorización excepcional de validaciones (coordinación).',
            'publicacion.ejecutar' => 'Disparo y ejecución de cortes de publicación.',
            'publicacion.autorizar' => 'Autorización de publicación (coordinación/informática).',
            'integraciones.ingesta' => 'Ingesta de imágenes desde PREP Casilla/CRID/escáneres.',
            'simulacion.ejecutar' => 'Carga de paquetes simulados y simulacros.',
            'operacion.monitoreo' => 'Monitoreo, salud y reportes operativos.',
            'auditoria.consultar' => 'Consulta de bitácoras de auditoría y custodia.',
            'administracion.gestionar' => 'Administración de usuarios, roles y permisos.',
        ];

        foreach ($permisos as $clave => $descripcion) {
            Permiso::query()->updateOrCreate(
                ['clave' => $clave],
                ['descripcion' => $descripcion],
            );
        }

        $roles = [
            'admin_sistema' => [
                'nombre' => 'Administrador del sistema',
                'permisos' => array_keys($permisos),
            ],
            'coordinacion_operacion' => [
                'nombre' => 'Coordinación de Operación PREP',
                'permisos' => [
                    'catalogos.consultar', 'acopio.ejecutar', 'actas.consultar', 'publicacion.ejecutar',
                    'publicacion.autorizar', 'operacion.monitoreo', 'auditoria.consultar',
                ],
            ],
            'coordinacion_validacion' => [
                'nombre' => 'Coordinación de Validación',
                'permisos' => [
                    'catalogos.consultar', 'actas.consultar', 'validacion.ejecutar',
                    'validacion.autorizar', 'auditoria.consultar',
                ],
            ],
            'capturista' => [
                'nombre' => 'Capturista',
                'permisos' => ['catalogos.consultar', 'actas.consultar', 'captura.ejecutar'],
            ],
            'verificador' => [
                'nombre' => 'Verificador',
                'permisos' => ['catalogos.consultar', 'actas.consultar', 'verificacion.ejecutar'],
            ],
            'validador' => [
                'nombre' => 'Validador',
                'permisos' => ['catalogos.consultar', 'actas.consultar', 'validacion.ejecutar'],
            ],
            'devops_sre' => [
                'nombre' => 'DevOps / SRE',
                'permisos' => ['operacion.monitoreo', 'auditoria.consultar', 'catalogos.consultar'],
            ],
            'seguridad_info' => [
                'nombre' => 'Seguridad de la información',
                'permisos' => ['auditoria.consultar'],
            ],
            'consulta_auditoria' => [
                'nombre' => 'Consulta / auditoría',
                'permisos' => ['catalogos.consultar', 'actas.consultar', 'auditoria.consultar'],
            ],
        ];

        foreach ($roles as $clave => $definicion) {
            $rol = Rol::query()->updateOrCreate(
                ['clave' => $clave],
                ['nombre' => $definicion['nombre']],
            );

            $rol->permisos()->sync(
                Permiso::query()
                    ->whereIn('clave', $definicion['permisos'])
                    ->pluck('id')
            );
        }
    }
}
