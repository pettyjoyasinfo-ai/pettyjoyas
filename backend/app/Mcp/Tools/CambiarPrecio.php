<?php

namespace App\Mcp\Tools;

use App\Mcp\ProductCatalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('cambiar_precio')]
#[Description('Cambia el precio base de UN producto (en pesos enteros, sin centavos). Si el producto tiene un descuento activo, en la tienda se sigue aplicando sobre este precio.')]
#[IsIdempotent]
class CambiarPrecio extends ProductTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'producto' => $schema->string()->description('Id, código de barras o nombre exacto del producto.')->required(),
            'precio' => $schema->integer()->min(0)->description('Precio nuevo en pesos enteros. Ej: 48000.')->required(),
        ];
    }

    protected function run(Request $request): string
    {
        $data = $request->validate([
            'producto' => ['required', 'string', 'max:255'],
            'precio' => ['required', 'integer', 'min:0', 'max:100000000'],
        ]);
        $product = ProductCatalog::findProduct($data['producto']);

        $old = (int) $product->price;
        $new = (int) $data['precio'];
        if ($old === $new) {
            return "\"{$product->name}\" ya cuesta ".ProductCatalog::money($new).'. No cambié nada.';
        }

        $before = ProductCatalog::snapshot($product);
        $product->update(['price' => $new]);
        $summary = "Precio de \"{$product->name}\": ".ProductCatalog::money($old).' → '.ProductCatalog::money($new);
        ProductCatalog::record($this->userId($request), $product, 'precio', $summary, $before, ProductCatalog::snapshot($product->fresh('variants')));

        return $summary.'.';
    }
}
