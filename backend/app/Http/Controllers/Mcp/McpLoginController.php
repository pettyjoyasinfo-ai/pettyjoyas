<?php

namespace App\Http\Controllers\Mcp;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Pantalla "Iniciar sesión con Petty Joyas" del conector de Claude (MCP).
 *
 * Claude manda a la persona a /oauth/authorize; si no tiene sesión, Passport la trae acá
 * (ruta "login"). Con email y contraseña del panel se abre una sesión en el guard
 * "mcp_web" y se vuelve a la autorización. Solo administradores activos.
 */
class McpLoginController extends Controller
{
    public function show()
    {
        return view('mcp.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Ingresá tu email.',
            'email.email' => 'Ese email no es válido.',
            'password.required' => 'Ingresá tu contraseña.',
        ]);

        $guard = Auth::guard('mcp_web');

        if (! $guard->attempt($credentials)) {
            throw ValidationException::withMessages(['email' => 'Email o contraseña incorrectos.']);
        }

        /** @var \App\Models\McpUser $user */
        $user = $guard->user();
        if (! $user->canUseMcp()) {
            $guard->logout();
            throw ValidationException::withMessages([
                'email' => 'Solo un administrador de Petty Joyas puede conectar Claude.',
            ]);
        }

        $request->session()->regenerate();

        return redirect()->intended('/');
    }

    /** "Usar otra cuenta": cierra la sesión y vuelve a la autorización, que pide login de nuevo. */
    public function logout(Request $request)
    {
        $back = url()->previous();
        Auth::guard('mcp_web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->to(str_contains($back, '/oauth/authorize') ? $back : route('login'));
    }
}
