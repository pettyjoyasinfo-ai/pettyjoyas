<?php

use App\Mcp\Servers\PettyJoyasServer;
use Laravel\Mcp\Facades\Mcp;

// Conector de Claude (MCP) para administrar productos. Claude se registra solo (OAuth con
// registro dinámico, limitado a claude.ai / claude.com en config/mcp.php) y la persona
// entra con su usuario de administrador del panel (ver McpLoginController).
Mcp::oauthRoutes();

Mcp::web('/mcp/productos', PettyJoyasServer::class)
    ->middleware(['auth:mcp', 'mcp.admin', 'throttle:120,1']);
