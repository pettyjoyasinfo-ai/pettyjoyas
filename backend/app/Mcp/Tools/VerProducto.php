<?php

namespace App\Mcp\Tools;

use App\Mcp\ProductCatalog;
use App\Models\ProductChangeLog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('ver_producto')]
#[Description('Muestra la ficha completa de un producto: categoría, precio, estado, stock por variante (talle, material…) con el id de cada variante, y sus últimos cambios hechos desde Claude.')]
#[IsReadOnly]
class VerProducto extends ProductTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'producto' => $schema->string()->description('Id, código de barras o nombre exacto del producto.')->required(),
        ];
    }

    protected function run(Request $request): string
    {
        $data = $request->validate(['producto' => ['required', 'string', 'max:255']]);
        $product = ProductCatalog::findProduct($data['producto'], includeArchived: true);

        $logs = ProductChangeLog::with('user')->where('product_id', $product->id)->latest('id')->take(5)->get();
        $history = $logs->isEmpty()
            ? ''
            : "\n\nÚltimos cambios desde Claude:\n".$logs->map(fn ($l) => '  - '.$l->created_at->setTimezone('America/Argentina/Buenos_Aires')->format('d/m/Y H:i')
                ." · {$l->user?->name} · {$l->summary}")->implode("\n");

        return ProductCatalog::describe($product).$history;
    }
}
