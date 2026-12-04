<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Conector de Claude: después de auth:mcp (token OAuth válido) se vuelve a chequear que
 * el usuario siga siendo administrador y esté activo. Si lo pasaron a vendedor o lo
 * desactivaron, su conexión deja de funcionar aunque el token no haya vencido.
 */
class EnsureMcpAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! method_exists($user, 'canUseMcp') || ! $user->canUseMcp()) {
            return response()->json(['message' => 'Solo un administrador de Petty Joyas puede usar este conector.'], 403);
        }

        return $next($request);
    }
}
