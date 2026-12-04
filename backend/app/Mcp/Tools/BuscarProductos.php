<?php

namespace App\Mcp\Tools;

use App\Mcp\ProductCatalog;
use App\Models\Product;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('buscar_productos')]
#[Description('Busca productos de Petty Joyas por texto (nombre o código de barras), categoría y estado. Devuelve una línea por producto con id, nombre, categoría, precio (pesos), stock total y estado. Usá el id para las demás herramientas.')]
#[IsReadOnly]
class BuscarProductos extends ProductTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'texto' => $schema->string()->description('Parte del nombre o código de barras. Vacío = todos.'),
            'categoria' => $schema->string()->description('Slug, id o nombre de la categoría (incluye sus subcategorías).'),
            'estado' => $schema->string()
                ->enum(['todos', 'con_stock', 'sin_stock', 'stock_bajo', 'ocultos', 'archivados'])
                ->description('stock_bajo = queda 1 unidad. archivados = dados de baja. Por defecto "todos" (sin archivados).'),
            'limite' => $schema->integer()->min(1)->max(100)->description('Máximo de resultados (por defecto 30).'),
        ];
    }

    protected function run(Request $request): string
    {
        $data = $request->validate([
            'texto' => ['nullable', 'string', 'max:120'],
            'categoria' => ['nullable', 'string', 'max:120'],
            'estado' => ['nullable', 'in:todos,con_stock,sin_stock,stock_bajo,ocultos,archivados'],
            'limite' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $estado = $data['estado'] ?? 'todos';

        $query = Product::query()->with(['category', 'variants'])
            ->where('active', $estado !== 'archivados');

        if ($text = trim($data['texto'] ?? '')) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$text}%")
                ->orWhere('barcode', $text)
                ->orWhereHas('variants', fn ($v) => $v->where('barcode', $text)));
        }
        if (! empty($data['categoria'])) {
            $query->whereIn('category_id', ProductCatalog::categoryWithChildrenIds(ProductCatalog::findCategory($data['categoria'])));
        }
        if ($estado === 'ocultos') {
            $query->where('hidden', true);
        }

        // El stock vive en dos lugares (producto simple o suma de variantes): se filtra después.
        $products = $query->orderBy('name')->get()->filter(fn (Product $p) => match ($estado) {
            'con_stock' => ProductCatalog::totalStock($p) > 0,
            'sin_stock' => ProductCatalog::totalStock($p) <= 0,
            'stock_bajo' => ProductCatalog::totalStock($p) === 1,
            default => true,
        })->values();

        $limit = $data['limite'] ?? 30;
        $total = $products->count();
        $header = $total > $limit ? "{$total} productos (muestro los primeros {$limit}):\n" : "{$total} productos:\n";

        return $header.ProductCatalog::list($products->take($limit));
    }
}
