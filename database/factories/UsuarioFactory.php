<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Identidad\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Usuario>
 */
class UsuarioFactory extends Factory
{
    protected $model = Usuario::class;

    public function definition(): array
    {
        $nombre = $this->faker->lastName().' '.$this->faker->lastName();

        return [
            'user_id' => User::factory(),
            'username' => $this->faker->unique()->userName(),
            'nombre_completo' => $nombre,
            'email' => $this->faker->unique()->safeEmail(),
            'mfa_habilitado' => false,
            'activo' => true,
        ];
    }

    public function inactivo(): static
    {
        return $this->state(['activo' => false]);
    }
}
