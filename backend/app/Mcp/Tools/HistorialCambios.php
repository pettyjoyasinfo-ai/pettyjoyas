<?php

namespace App\Mcp\Tools;

use App\Mcp\ProductCatalog;
use App\Models\ProductChangeLog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('historial_cambios')]
#[Description('Muestra los últimos cambios de productos hechos desde Claude (quién, cuándo y qué), de todos los productos o de uno.')]
#[IsReadOnly]
class HistorialCambios extends ProductTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'producto' => $schema->string()->description('Opcional: id, código o nombre exacto para ver solo ese producto.'),
            'limite' => $schema->integer()->min(1)->max(100)->description('Cuántos cambios (por defecto 20).'),
        ];
    }

    protected function run(Request $request): string
    {
        $data = $request->validate([
            'producto' => ['nullable', 'string', 'max:255'],
            'limite' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = ProductChangeLog::with('user')->latest('id');
        if (! empty($data['producto'])) {
            $query->where('product_id', ProductCatalog::findProduct($data['producto'], includeArchived: true)->id);
        }
        $logs = $query->take($data['limite'] ?? 20)->get();

        if ($logs->isEmpty()) {
            return 'Todavía no hay cambios hechos desde Claude.';
        }

        return $logs->map(fn ($l) => $l->created_at->setTimezone('America/Argentina/Buenos_Aires')->format('d/m/Y H:i')
            .' · '.($l->user?->name ?? '—').' · '.$l->summary)->implode("\n");
    }
}
