<?php

namespace App\Mcp\Tools;

use App\Mcp\ProductCatalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('cambiar_stock')]
#[Description('Cambia el stock de un producto. Si el producto tiene variantes (talles, materiales…), el stock es por variante: indicá cuál con "variante" (su etiqueta, ej. "14", o su id). modo: fijar (queda en esa cantidad), sumar (ingresaron unidades) o restar.')]
class CambiarStock extends ProductTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'producto' => $schema->string()->description('Id, código de barras o nombre exacto del producto.')->required(),
            'variante' => $schema->string()->description('Etiqueta o id de la variante (obligatorio si el producto tiene variantes).'),
            'modo' => $schema->string()->enum(['fijar', 'sumar', 'restar'])->description('Por defecto "fijar".'),
            'cantidad' => $schema->integer()->min(0)->description('Unidades.')->required(),
        ];
    }

    protected function run(Request $request): string
    {
        $data = $request->validate([
            'producto' => ['required', 'string', 'max:255'],
            'variante' => ['nullable', 'string', 'max:120'],
            'modo' => ['nullable', 'in:fijar,sumar,restar'],
            'cantidad' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);
        $product = ProductCatalog::findProduct($data['producto']);
        $mode = $data['modo'] ?? 'fijar';
        $qty = (int) $data['cantidad'];

        $target = $product;
        $label = "\"{$product->name}\"";
        if ($product->variants->isNotEmpty()) {
            if (empty($data['variante'])) {
                throw new \RuntimeException("\"{$product->name}\" tiene variantes: indicá cuál. Opciones: "
                    .$product->variants->map(fn ($v) => "{$v->label} (stock {$v->stock})")->implode(', ').'.');
            }
            $target = ProductCatalog::findVariant($product, $data['variante']);
            $label .= " · {$target->label}";
        } elseif (! empty($data['variante'])) {
            throw new \RuntimeException("\"{$product->name}\" no tiene variantes: el stock es del producto. Sacá \"variante\".");
        }

        $old = (int) $target->stock;
        $new = match ($mode) {
            'sumar' => $old + $qty,
            'restar' => $old - $qty,
            default => $qty,
        };
        if ($new < 0) {
            throw new \RuntimeException("No se puede: {$label} tiene {$old} y quedaría en {$new}.");
        }
        if ($new === $old) {
            return "{$label} ya tiene stock {$old}. No cambié nada.";
        }

        $before = ProductCatalog::snapshot($product);
        $target->update(['stock' => $new]);
        $summary = "Stock de {$label}: {$old} → {$new}";
        ProductCatalog::record($this->userId($request), $product, 'stock', $summary, $before, ProductCatalog::snapshot($product->fresh('variants')));

        $note = $new === 0 ? ' Ese talle/producto queda sin stock en la tienda.' : '';

        return $summary.'.'.$note;
    }
}
