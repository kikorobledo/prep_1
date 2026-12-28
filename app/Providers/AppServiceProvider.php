<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Rate limiting de la API pública (RD-073): 60 peticiones/minuto por
        // IP. Los difusores oficiales podrán recibir límites ampliados por
        // token cuando el Consejo ratifique el contrato de difusión.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));

        // Rate limiting de la ingesta de integraciones (RD-073): por token de
        // servicio (la ruta exige auth:sanctum; la IP es respaldo defensivo).
        RateLimiter::for('ingesta', function (Request $request): Limit {
            $limite = (int) explode(',', (string) config('prep.ingesta.rate_limit', '30'))[0];
            $usuario = $request->user();

            return Limit::perMinute($limite)->by($usuario !== null ? $usuario->id : $request->ip());
        });

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
