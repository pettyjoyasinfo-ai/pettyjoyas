<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

/**
 * El mismo usuario del panel (tabla users), visto por el conector de Claude (MCP).
 *
 * El panel usa tokens de Sanctum (App\Models\User); el conector usa OAuth con Passport,
 * cuyo trait de tokens choca con el de Sanctum (mismos métodos, otra firma). Por eso es
 * un modelo aparte sobre la misma tabla, usado solo en los guards "mcp" y "mcp_web"
 * (ver config/auth.php). No se crean usuarios desde acá.
 */
class McpUser extends Authenticatable implements OAuthenticatable
{
    use HasApiTokens;

    protected $table = 'users';

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => UserRole::class,
            'active' => 'boolean',
        ];
    }

    /** Solo administradores activos pueden conectar Claude. */
    public function canUseMcp(): bool
    {
        return $this->role === UserRole::Admin && $this->active !== false;
    }
}
