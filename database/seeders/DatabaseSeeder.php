<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed de la aplicación: catálogos maestros, roles/permisos y usuario
     * administrador de desarrollo. Los catálogos territoriales oficiales se
     * cargan por ETL (catalog:import) desde fuentes IEM/INE, nunca desde los
     * CSV de prueba en ambientes del tercero (RD-059/RD-063).
     */
    public function run(): void
    {
        $this->call([
            CatalogosMaestrosSeeder::class,
            RolesPermisosSeeder::class,
            UsuarioAdminSeeder::class,
        ]);
    }
}
