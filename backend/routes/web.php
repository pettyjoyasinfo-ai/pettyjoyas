<?php

use Illuminate\Support\Facades\Route;

// La raíz del backend (api.pettyjoyas.com.ar) no tiene nada que mostrar: lleva a la tienda.
Route::get('/', fn () => redirect()->away('https://www.pettyjoyas.com.ar'));

// Conector de Claude (MCP): pantalla "Iniciar sesión con Petty Joyas". Se llama "login"
// porque es adonde Passport manda a quien llega a /oauth/authorize sin sesión.
Route::get('/mcp/login', [\App\Http\Controllers\Mcp\McpLoginController::class, 'show'])->name('login');
Route::post('/mcp/login', [\App\Http\Controllers\Mcp\McpLoginController::class, 'login'])
    ->middleware('throttle:6,1')
    ->name('mcp.login.submit');
Route::post('/mcp/logout', [\App\Http\Controllers\Mcp\McpLoginController::class, 'logout'])->name('mcp.logout');
