<?php

namespace App\Mcp\Tools;

use App\Actions\Products\CreateProductAction;
use App\Mcp\ProductCatalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('crear_producto')]
#[Description('Da de alta un producto nuevo (sin fotos: se agregan después desde el panel). Precio en pesos enteros. Si tiene talles u otras variantes, pasalas en "variantes" con el stock de cada una; si no, usá "stock". Por defecto queda publicado; con oculto=true queda guardado sin mostrarse en la tienda.')]
class CrearProducto extends ProductTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'nombre' => $schema->string()->description('Nombre del producto.')->required(),
            'categoria' => $schema->string()->description('Slug, id o nombre de la categoría (usá listar_categorias).')->required(),
            'precio' => $schema->integer()->min(0)->description('Precio en pesos enteros.')->required(),
            'stock' => $schema->integer()->min(0)->description('Stock si NO tiene variantes.'),
            'descripcion_corta' => $schema->string()->description('Resumen para el listado (hasta 1000 caracteres).'),
            'descripcion' => $schema->string()->description('Descripción completa.'),
            'variantes' => $schema->array()->items($schema->object([
                'etiqueta' => $schema->string()->description('Ej: "14", "Oro", "45 cm".')->required(),
                'tipo' => $schema->string()->enum(['talle', 'material', 'color', 'largo', 'piedra', 'peso', 'variante'])
                    ->description('Por defecto "talle".'),
                'stock' => $schema->integer()->min(0),
                'ajuste_precio' => $schema->integer()->description('Pesos a sumar o restar al precio para esta variante.'),
            ]))->description('Talles u otras variantes, cada una con su stock.'),
            'oculto' => $schema->boolean()->description('true = se guarda sin mostrarse en la tienda.'),
        ];
    }

    protected function run(Request $request): string
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'categoria' => ['required', 'string', 'max:120'],
            'precio' => ['required', 'integer', 'min:0', 'max:100000000'],
            'stock' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'descripcion_corta' => ['nullable', 'string', 'max:1000'],
            'descripcion' => ['nullable', 'string', 'max:10000'],
            'variantes' => ['nullable', 'array', 'max:60'],
            'variantes.*.etiqueta' => ['required', 'string', 'max:100'],
            'variantes.*.tipo' => ['nullable', 'in:talle,material,color,largo,piedra,peso,variante'],
            'variantes.*.stock' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'variantes.*.ajuste_precio' => ['nullable', 'integer', 'min:-100000000', 'max:100000000'],
            'oculto' => ['nullable', 'boolean'],
        ]);
        $category = ProductCatalog::findCategory($data['categoria']);

        $variants = collect($data['variantes'] ?? [])->map(fn ($v) => [
            'label' => trim($v['etiqueta']),
            'type' => $v['tipo'] ?? 'talle',
            'value' => trim($v['etiqueta']),
            'stock' => (int) ($v['stock'] ?? 0),
            'price_delta' => (int) ($v['ajuste_precio'] ?? 0),
        ])->values()->all();

        $product = app(CreateProductAction::class)->execute([
            'name' => trim($data['nombre']),
            'category_id' => $category->id,
            'price' => (int) $data['precio'],
            'stock' => $variants ? 0 : (int) ($data['stock'] ?? 0),
            'short_description' => $data['descripcion_corta'] ?? null,
            'description' => $data['descripcion'] ?? null,
            'variants' => $variants,
            'hidden' => (bool) ($data['oculto'] ?? false),
        ], $this->userId($request));

        ProductCatalog::record($this->userId($request), $product, 'alta',
            "Alta de \"{$product->name}\" en {$category->name} a ".ProductCatalog::money((int) $product->price), null, ProductCatalog::snapshot($product));

        return "Producto creado.\n".ProductCatalog::describe($product)."\n\nNo tiene fotos: se cargan desde el panel (Productos → editar).";
    }
}
