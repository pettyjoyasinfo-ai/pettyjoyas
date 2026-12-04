<?php

namespace App\Mcp;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductChangeLog;
use App\Models\ProductVariant;
use App\Support\RevalidateFrontend;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Lo que comparten las herramientas del conector de Claude: encontrar productos y
 * categorías como los nombra una persona, describirlos en texto claro, registrar
 * cada cambio y avisarle a la tienda que se actualice.
 *
 * Montos siempre en pesos enteros (como en todo el sistema, nunca centavos).
 */
class ProductCatalog
{
    /**
     * Producto por id, código de barras, slug o nombre exacto (sin distinguir mayúsculas).
     * Los nombres se pueden repetir: si hay más de uno con ese nombre se pide el id.
     */
    public static function findProduct(string|int $ref, bool $includeArchived = false): Product
    {
        $ref = trim((string) $ref);
        $query = fn () => Product::query()
            ->with(['category.parent', 'variants'])
            ->when(! $includeArchived, fn ($q) => $q->where('active', true));

        if (ctype_digit($ref) && ($p = $query()->find((int) $ref))) {
            return $p;
        }
        if ($p = $query()->where('barcode', $ref)->first()) {
            return $p;
        }
        if ($v = ProductVariant::where('barcode', $ref)->first()) {
            if ($p = $query()->find($v->product_id)) {
                return $p;
            }
        }
        if ($p = $query()->where('slug', $ref)->first()) {
            return $p;
        }

        $byName = $query()->whereRaw('LOWER(name) = ?', [mb_strtolower($ref)])->get();
        if ($byName->count() === 1) {
            return $byName->first();
        }
        if ($byName->count() > 1) {
            throw new RuntimeException("Hay {$byName->count()} productos llamados \"{$ref}\". Indicá cuál por id: "
                .$byName->map(fn (Product $p) => "#{$p->id} ({$p->category?->name}, \${$p->price})")->implode('; ').'.');
        }

        throw new RuntimeException("No encontré el producto \"{$ref}\". Buscalo con buscar_productos y usá su id.");
    }

    /** Categoría por id, slug o nombre. Con nombres repetidos ("Anillos" de plata, de oro…) pide el slug. */
    public static function findCategory(string|int $ref): Category
    {
        $ref = trim((string) $ref);
        if (ctype_digit($ref) && ($c = Category::find((int) $ref))) {
            return $c;
        }
        if ($c = Category::where('slug', $ref)->first()) {
            return $c;
        }

        $byName = Category::with('parent')->whereRaw('LOWER(name) = ?', [mb_strtolower($ref)])->get();
        if ($byName->count() === 1) {
            return $byName->first();
        }
        if ($byName->count() > 1) {
            throw new RuntimeException("Hay varias categorías \"{$ref}\": "
                .$byName->map(fn (Category $c) => "{$c->slug} (dentro de {$c->parent?->name})")->implode(', ')
                .'. Usá el slug.');
        }

        throw new RuntimeException("No encontré la categoría \"{$ref}\". Usá listar_categorias.");
    }

    /** La variante de un producto por id o por etiqueta ("14", "Talle 14", "Oro"). */
    public static function findVariant(Product $product, string|int $ref): ProductVariant
    {
        $ref = trim((string) $ref);
        $norm = fn (?string $s) => preg_replace('/^(talle|n\s*[°º.]?)\s*/u', '', mb_strtolower(trim((string) $s)));

        $match = $product->variants->first(fn (ProductVariant $v) => (string) $v->id === $ref)
            ?? $product->variants->first(fn (ProductVariant $v) => mb_strtolower($v->label) === mb_strtolower($ref))
            ?? $product->variants->first(fn (ProductVariant $v) => $norm($v->label) === $norm($ref));

        if (! $match) {
            throw new RuntimeException("\"{$product->name}\" no tiene la variante \"{$ref}\". Tiene: "
                .$product->variants->map(fn ($v) => "{$v->label} (id {$v->id})")->implode(', ').'.');
        }

        return $match;
    }

    /** Ids de la categoría y de todas sus subcategorías. */
    public static function categoryWithChildrenIds(Category $category): array
    {
        return Category::idsIncludingDescendants($category->slug);
    }

    public static function totalStock(Product $product): int
    {
        return $product->variants->isNotEmpty()
            ? (int) $product->variants->sum('stock')
            : (int) $product->stock;
    }

    /** Estado legible: publicado / oculto / archivado (dado de baja). */
    public static function status(Product $product): string
    {
        if (! $product->active) {
            return 'archivado (dado de baja)';
        }

        return $product->hidden ? 'oculto en la tienda' : 'publicado';
    }

    /** Una línea por producto, para listados. */
    public static function line(Product $product): string
    {
        $cat = $product->category?->name ?? 'sin categoría';
        $stock = self::totalStock($product);

        return "#{$product->id} · {$product->name} · {$cat} · \$".number_format($product->price, 0, ',', '.')
            ." · stock {$stock} · ".self::status($product);
    }

    /** Ficha completa en texto. */
    public static function describe(Product $product): string
    {
        $product->loadMissing(['category.parent', 'variants']);
        $cat = $product->category
            ? ($product->category->parent ? "{$product->category->parent->name} › " : '').$product->category->name." ({$product->category->slug})"
            : 'sin categoría';

        $lines = [
            "Producto #{$product->id}: {$product->name}",
            "Categoría: {$cat}",
            'Precio: $'.number_format($product->price, 0, ',', '.'),
            'Estado: '.self::status($product),
            'Stock total: '.self::totalStock($product),
            'Código: '.($product->barcode ?: '—'),
            'Link: '.rtrim(config('services.frontend.url', 'https://www.pettyjoyas.com.ar'), '/')."/producto/{$product->slug}",
        ];
        if ($product->short_description) {
            $lines[] = 'Descripción corta: '.$product->short_description;
        }
        if ($product->variants->isNotEmpty()) {
            $lines[] = 'Variantes:';
            foreach ($product->variants as $v) {
                $delta = $v->price_delta ? ' (precio '.($v->price_delta > 0 ? '+' : '').'$'.number_format($v->price_delta, 0, ',', '.').')' : '';
                $lines[] = "  - {$v->label} [{$v->type}".($v->group ? " · {$v->group}" : '')."] · stock {$v->stock}{$delta} · id {$v->id}";
            }
        }

        return implode("\n", $lines);
    }

    /** Estado guardable del producto, para el registro de cambios (antes / después). */
    public static function snapshot(Product $product): array
    {
        $product->loadMissing('variants');

        return [
            'name' => $product->name,
            'category_id' => $product->category_id,
            'price' => (int) $product->price,
            'stock' => (int) $product->stock,
            'active' => (bool) $product->active,
            'hidden' => (bool) $product->hidden,
            'variants' => $product->variants->map(fn ($v) => [
                'id' => $v->id, 'label' => $v->label, 'stock' => (int) $v->stock, 'price_delta' => (int) $v->price_delta,
            ])->values()->all(),
        ];
    }

    /** Registra el cambio y le avisa a la tienda para que muestre lo nuevo enseguida. */
    public static function record(?int $userId, Product $product, string $action, string $summary, ?array $before, ?array $after): void
    {
        ProductChangeLog::create([
            'user_id' => $userId,
            'product_id' => $product->id,
            'source' => 'mcp',
            'action' => $action,
            'summary' => mb_substr($summary, 0, 500),
            'before' => $before,
            'after' => $after,
        ]);

        RevalidateFrontend::product($product->slug);
    }

    /** @param  Collection<int, Product>  $products */
    public static function list(Collection $products, string $empty = 'No hay productos que coincidan.'): string
    {
        return $products->isEmpty() ? $empty : $products->map(fn (Product $p) => self::line($p))->implode("\n");
    }

    public static function money(int $amount): string
    {
        return '$'.number_format($amount, 0, ',', '.');
    }
}
