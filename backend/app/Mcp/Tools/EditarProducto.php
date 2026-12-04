<?php

namespace App\Mcp\Tools;

use App\Actions\Products\UpdateProductAction;
use App\Mcp\ProductCatalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('editar_producto')]
#[Description('Edita datos de un producto: nombre, categoría, descripciones, y agrega variantes nuevas (talles, materiales…) con su stock. Solo cambia lo que mandes. Para precio o stock usá cambiar_precio / cambiar_stock; no borra variantes (a una que ya no se vende ponele stock 0).')]
class EditarProducto extends ProductTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'producto' => $schema->string()->description('Id, código de barras o nombre exacto del producto.')->required(),
            'nombre' => $schema->string()->description('Nombre nuevo.'),
            'categoria' => $schema->string()->description('Categoría nueva (slug, id o nombre).'),
            'descripcion_corta' => $schema->string()->description('Resumen nuevo (hasta 1000 caracteres).'),
            'descripcion' => $schema->string()->description('Descripción completa nueva.'),
            'agregar_variantes' => $schema->array()->items($schema->object([
                'etiqueta' => $schema->string()->required(),
                'tipo' => $schema->string()->enum(['talle', 'material', 'color', 'largo', 'piedra', 'peso', 'variante']),
                'stock' => $schema->integer()->min(0),
                'ajuste_precio' => $schema->integer(),
            ]))->description('Variantes nuevas a sumar a las que ya tiene.'),
        ];
    }

    protected function run(Request $request): string
    {
        $data = $request->validate([
            'producto' => ['required', 'string', 'max:255'],
            'nombre' => ['nullable', 'string', 'max:255'],
            'categoria' => ['nullable', 'string', 'max:120'],
            'descripcion_corta' => ['nullable', 'string', 'max:1000'],
            'descripcion' => ['nullable', 'string', 'max:10000'],
            'agregar_variantes' => ['nullable', 'array', 'max:60'],
            'agregar_variantes.*.etiqueta' => ['required', 'string', 'max:100'],
            'agregar_variantes.*.tipo' => ['nullable', 'in:talle,material,color,largo,piedra,peso,variante'],
            'agregar_variantes.*.stock' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'agregar_variantes.*.ajuste_precio' => ['nullable', 'integer', 'min:-100000000', 'max:100000000'],
        ]);
        $product = ProductCatalog::findProduct($data['producto']);
        $before = ProductCatalog::snapshot($product);

        $update = [];
        $changes = [];
        if (! empty($data['nombre']) && trim($data['nombre']) !== $product->name) {
            $update['name'] = trim($data['nombre']);
            $changes[] = "nombre → \"{$update['name']}\"";
        }
        if (! empty($data['categoria'])) {
            $category = ProductCatalog::findCategory($data['categoria']);
            if ($category->id !== $product->category_id) {
                $update['category_id'] = $category->id;
                $changes[] = "categoría → {$category->name}";
            }
        }
        foreach (['descripcion_corta' => 'short_description', 'descripcion' => 'description'] as $in => $col) {
            if (array_key_exists($in, $data) && $data[$in] !== null && $data[$in] !== $product->{$col}) {
                $update[$col] = $data[$in];
                $changes[] = str_replace('_', ' ', $in).' actualizada';
            }
        }

        // UpdateProductAction reemplaza la lista completa de variantes: se mandan las que
        // ya tiene (con su id y stock actual, sin tocarlas) más las nuevas.
        $new = collect($data['agregar_variantes'] ?? []);
        if ($new->isNotEmpty()) {
            $existing = $product->variants->map(fn ($v) => [
                'id' => $v->id, 'label' => $v->label, 'type' => $v->type, 'group' => $v->group, 'value' => $v->value,
                'price_delta' => (int) $v->price_delta, 'weight' => $v->weight, 'stock' => (int) $v->stock, 'image_url' => $v->image_url,
            ]);
            $dupes = $new->filter(fn ($v) => $product->variants->contains(fn ($e) => mb_strtolower($e->label) === mb_strtolower(trim($v['etiqueta']))));
            if ($dupes->isNotEmpty()) {
                throw new \RuntimeException('Ya existe la variante: '.$dupes->pluck('etiqueta')->implode(', ').'. Para cambiar su stock usá cambiar_stock.');
            }
            $update['variants'] = $existing->concat($new->map(fn ($v) => [
                'label' => trim($v['etiqueta']), 'type' => $v['tipo'] ?? 'talle', 'value' => trim($v['etiqueta']),
                'stock' => (int) ($v['stock'] ?? 0), 'price_delta' => (int) ($v['ajuste_precio'] ?? 0),
            ]))->values()->all();
            $changes[] = 'variantes nuevas: '.$new->pluck('etiqueta')->implode(', ');
        }

        if (! $update) {
            return "No había nada para cambiar en \"{$product->name}\".";
        }

        $product = app(UpdateProductAction::class)->execute($product, $update);
        $summary = "Edición de \"{$product->name}\": ".implode('; ', $changes);
        ProductCatalog::record($this->userId($request), $product, 'edicion', $summary, $before, ProductCatalog::snapshot($product));

        return $summary.".\n\n".ProductCatalog::describe($product);
    }
}
