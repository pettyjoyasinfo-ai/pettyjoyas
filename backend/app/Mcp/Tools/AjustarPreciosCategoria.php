<?php

namespace App\Mcp\Tools;

use App\Mcp\ProductCatalog;
use App\Models\Product;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('ajustar_precios_categoria')]
#[Description('Sube o baja en un porcentaje los precios de TODOS los productos de una categoría (y sus subcategorías), incluidos los ocultos, no los archivados. Siempre llamá primero con confirmar=false: devuelve la vista previa (cuántos productos y cómo quedan). Mostrásela a la persona y, solo si te dice que sí, volvé a llamar con confirmar=true y los mismos datos.')]
class AjustarPreciosCategoria extends ProductTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'categoria' => $schema->string()->description('Slug, id o nombre de la categoría.')->required(),
            'porcentaje' => $schema->number()->description('Ej: 10 sube 10%; -15 baja 15%.')->required(),
            'redondeo' => $schema->integer()->enum([1, 100, 500, 1000])
                ->description('Redondea el precio nuevo al múltiplo más cercano (por defecto 100).'),
            'confirmar' => $schema->boolean()->description('false = solo vista previa (por defecto). true = aplicar.'),
        ];
    }

    protected function run(Request $request): string
    {
        $data = $request->validate([
            'categoria' => ['required', 'string', 'max:120'],
            'porcentaje' => ['required', 'numeric', 'min:-90', 'max:300', 'not_in:0'],
            'redondeo' => ['nullable', 'integer', 'in:1,100,500,1000'],
            'confirmar' => ['nullable', 'boolean'],
        ], ['porcentaje.not_in' => 'El porcentaje no puede ser 0.']);

        $category = ProductCatalog::findCategory($data['categoria']);
        $round = (int) ($data['redondeo'] ?? 100);
        $factor = 1 + ((float) $data['porcentaje']) / 100;

        $products = Product::with('category')->where('active', true)
            ->whereIn('category_id', ProductCatalog::categoryWithChildrenIds($category))
            ->orderBy('name')->get();
        if ($products->isEmpty()) {
            return "La categoría \"{$category->name}\" no tiene productos activos.";
        }

        $changes = $products->map(fn (Product $p) => [
            'product' => $p,
            'old' => (int) $p->price,
            'new' => max(0, (int) (round($p->price * $factor / $round) * $round)),
        ])->filter(fn ($c) => $c['old'] !== $c['new'])->values();

        $sign = $data['porcentaje'] > 0 ? '+' : '';
        $title = "{$sign}{$data['porcentaje']}% en \"{$category->name}\" ({$category->slug}), redondeo a \${$round}";
        $rows = $changes->take(25)->map(fn ($c) => "  - #{$c['product']->id} {$c['product']->name}: "
            .ProductCatalog::money($c['old']).' → '.ProductCatalog::money($c['new']))->implode("\n");
        $more = $changes->count() > 25 ? "\n  … y ".($changes->count() - 25).' más.' : '';

        if (empty($data['confirmar'])) {
            return "VISTA PREVIA (todavía no se cambió nada) — {$title}: {$changes->count()} de {$products->count()} productos cambian de precio.\n"
                .$rows.$more."\n\nPara aplicarlo, llamá de nuevo con confirmar=true y los mismos datos.";
        }

        $userId = $this->userId($request);
        DB::transaction(function () use ($changes, $userId, $title) {
            foreach ($changes as $c) {
                $before = ProductCatalog::snapshot($c['product']);
                $c['product']->update(['price' => $c['new']]);
                ProductCatalog::record($userId, $c['product'], 'precio_masivo',
                    "Precio de \"{$c['product']->name}\": ".ProductCatalog::money($c['old']).' → '.ProductCatalog::money($c['new'])." ({$title})",
                    $before, ProductCatalog::snapshot($c['product']->fresh('variants')));
            }
        });

        return "Listo — {$title}: se actualizaron {$changes->count()} productos.\n".$rows.$more;
    }
}
