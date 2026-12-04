<?php

namespace App\Providers;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Respuestas sin envoltorio "data" para que el JSON calce con los tipos
        // del frontend (Product[], Category[]) sin transformaciones extra.
        JsonResource::withoutWrapping();

        // Modo prueba: si MAIL_TEST_REDIRECT está seteado, TODOS los correos
        // (clientes y admin) se redirigen a esa casilla. En producción se deja
        // vacío y cada correo llega a su destinatario real.
        if ($redirect = config('mail.test_redirect')) {
            Mail::alwaysTo($redirect);
        }

        // Conector de Claude (MCP): pantalla propia de "¿Conectar Claude?" y duración de los
        // accesos. El token dura poco y Claude lo renueva solo; si no se usa en 30 días hay
        // que volver a conectar.
        Passport::authorizationView('mcp.authorize');
        Passport::tokensExpireIn(now()->addHours(8));
        Passport::refreshTokensExpireIn(now()->addDays(30));
    }
}
