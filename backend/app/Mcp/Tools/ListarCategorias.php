<?php

namespace App\Mcp\Tools;

use App\Models\Category;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('listar_categorias')]
#[Description('Lista las categorías de la tienda en árbol (categoría › subcategoría) con su slug y cuántos productos activos tiene cada una. Varias subcategorías se llaman igual (ej. "Anillos" en Plata y en Oro): para elegir una usá el slug.')]
#[IsReadOnly]
class ListarCategorias extends ProductTool
{
    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    protected function run(Request $request): string
    {
        $categories = Category::withCount(['products' => fn ($q) => $q->where('active', true)])->orderBy('name')->get();
        $children = $categories->groupBy('parent_id');

        $lines = [];
        foreach ($children->get(null, collect()) as $root) {
            $lines[] = "{$root->name} — slug: {$root->slug} · {$root->products_count} productos";
            foreach ($children->get($root->id, collect()) as $child) {
                $lines[] = "  › {$child->name} — slug: {$child->slug} · {$child->products_count} productos";
            }
        }

        return $lines ? implode("\n", $lines) : 'No hay categorías cargadas.';
    }
}
