<?php

namespace App\Mcp\Tools;

use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use RuntimeException;

/**
 * Base de las herramientas de productos: corre la operación y convierte los errores
 * esperables (producto no encontrado, datos inválidos) en un mensaje claro para Claude,
 * en vez de un error del servidor.
 */
abstract class ProductTool extends Tool
{
    abstract protected function run(Request $request): string;

    public function handle(Request $request): Response
    {
        try {
            return Response::text($this->run($request));
        } catch (ValidationException $e) {
            return Response::error(collect($e->errors())->flatten()->implode(' '));
        } catch (RuntimeException $e) {
            return Response::error($e->getMessage());
        }
    }

    protected function userId(Request $request): ?int
    {
        return $request->user()?->getAuthIdentifier();
    }
}
