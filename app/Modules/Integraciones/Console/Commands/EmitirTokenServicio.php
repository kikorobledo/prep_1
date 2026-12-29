<?php

namespace App\Modules\Integraciones\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Emite un token de servicio para la ingesta (Fase 5, RD-056).
 *
 * Uso:
 *   php artisan prep:token-servicio "PREP Casilla producción" --dias=365
 *
 * El token se muestra UNA sola vez (no se guarda en claro): solo el hash.
 * Ability mínima `ingesta`; expiración configurable (default config
 * prep.ingesta.token_dias). El nombre del token identifica al responsable
 * (inventario de claves RD-056). Los tokens se rotan antes de su expiración.
 */
class EmitirTokenServicio extends Command
{
    protected $signature = 'prep:token-servicio
                            {nombre : Nombre del servicio/responsable (inventario RD-056)}
                            {--dias= : Días de expiración (default prep.ingesta.token_dias)}';

    protected $description = 'Emite un token Sanctum de ability `ingesta` para integraciones (se muestra una sola vez)';

    public function handle(): int
    {
        $nombre = (string) $this->argument('nombre');
        $dias = (int) ($this->input->getOption('dias') ?: config('prep.ingesta.token_dias', 365));

        if ($dias < 1) {
            $this->error('Los días de expiración deben ser >= 1.');

            return self::FAILURE;
        }

        // Cuenta de servicio dedicada (tokenable Sanctum). Email interno y
        // contraseña aleatoria no utilizable: el login humano no procede; la
        // cuenta solo porta tokens de ingesta (RD-056).
        $user = User::query()->firstOrCreate(
            ['email' => 'servicio-'.Str::slug($nombre, '-').'@prep.iem.local'],
            [
                'name' => $nombre,
                'password' => Str::random(64),
                'email_verified_at' => now(),
            ],
        );

        $token = $user->createToken($nombre, ['ingesta'], now()->addDays($dias));

        /** @var PersonalAccessToken $registro */
        $registro = $token->accessToken;

        $this->info('Token de servicio emitido (RD-056):');
        $this->line('  Servicio:   '.$nombre);
        $this->line('  Ability:    ingesta');
        $this->line('  Expira:     '.$registro->expires_at?->toDateTimeString());
        $this->line('  Token:      '.$token->plainTextToken);
        $this->warn('Guarde el token ahora: solo se muestra una vez. Entregue por canal seguro al responsable.');

        return self::SUCCESS;
    }
}
