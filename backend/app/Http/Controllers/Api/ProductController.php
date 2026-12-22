<?php

namespace App\Http\Controllers\Api;

use App\Actions\Products\CreateProductAction;
use App\Actions\Products\UpdateProductAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Inventory\InventoryService;
use App\Services\Discounts\DiscountService;
use App\Support\RevalidateFrontend;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function __construct(
        private InventoryService $inventory,
        private DiscountService $discounts,
    ) {}

    public function index(Request $request)
    {
        $query = Product::query()->with(['category.parent', 'variants', 'images'])->where('active', true);

        // La tienda pública no debe listar productos sin stock (ni el simple ni
        // el que tiene TODAS sus variantes en 0) ni los ocultados a mano — pero
        // el panel admin sigue viéndolos todos, para poder reponerlos o volver
        // a publicarlos. Alcanza con que UNA variante tenga stock para que el
        // producto siga apareciendo.
        if (! $request->user('sanctum')?->isStaff()) {
            $this->hideOutOfStock($query);
            $query->where('hidden', false);
        }

        if ($cat = $request->query('categoria')) {
            // Include products in subcategories of the selected category.
            $slugs = [$cat];
            $parent = \App\Models\Category::where('slug', $cat)->first();
            if ($parent) {
                $slugs = array_merge($slugs, \App\Models\Category::where('parent_id', $parent->id)->pluck('slug')->toArray());
            }
            $query->whereHas('category', fn ($q) => $q->whereIn('slug', $slugs));
        }
        if ($col = $request->query('coleccion')) {
            $query->where('collection', $col);
        }
        if ($mat = $request->query('material')) {
            $query->where(function ($q) use ($mat) {
                $q->whereHas('variants', fn ($v) => $v->where('type', 'material')->where('value', 'like', "%{$mat}%"))
                    ->orWhere('specs->material', 'like', "%{$mat}%");
            });
        }
        // ?talle=14 (filtro de anillos): solo anillos/alianzas con ESE talle en stock.
        if ($request->filled('talle')) {
            $query->whereIn('products.id', $this->productIdsWithRingSize((string) $request->query('talle')));
        }
        if ($request->filled('min')) {
            $query->where('price', '>=', (int) $request->query('min'));
        }
        if ($request->filled('max')) {
            $query->where('price', '<=', (int) $request->query('max'));
        }
        if ($request->boolean('oferta')) {
            $query->whereNotNull('compare_at_price')->whereColumn('compare_at_price', '>', 'price');
        }
        // "destacado" es la única marca editorial manual (el resto de los
        // badges se calculan al vuelo en ProductResource), así que se puede
        // filtrar en la consulta — evita traer todo el catálogo al front
        // sólo para quedarse con los destacados.
        if ($request->boolean('destacado')) {
            $query->whereJsonContains('badges', 'destacado');
        }
        if ($q = $request->query('q')) {
            $query->where(function ($w) use ($q) {
                $w->where('name', 'like', "%{$q}%")
                    ->orWhere('short_description', 'like', "%{$q}%")
                    ->orWhere('collection', 'like', "%{$q}%");
            });
        }

        match ($request->query('orden')) {
            'precio-asc' => $query->orderBy('price'),
            'precio-desc' => $query->orderByDesc('price'),
            'nuevos' => $query->orderByDesc('created_at'),
            default => $query->orderByDesc('rating'),
        };

        // Paginación opt-in: solo si viene ?page=, para no romper a los
        // consumidores existentes (home, destacados, ofertas, etc.) que
        // esperan un array plano con TODO el resultado.
        if ($request->filled('page')) {
            $perPage = min(60, max(1, (int) $request->query('per_page', 24)));
            $paginator = $query->paginate($perPage)->withQueryString();
            $items = collect($paginator->items());
            $this->attachStockBatch($items);
            $this->discounts->decorate($items, $request->query('promo'));
            $this->markRestrictedPaymentForStaff($items, $request);

            return ProductResource::collection($items)->additional([
                'meta' => [
                    'currentPage' => $paginator->currentPage(),
                    'lastPage' => $paginator->lastPage(),
                    'perPage' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
            ]);
        }

        // ?limit=N para secciones que muestran unos pocos productos (home:
        // destacados, nuevos, tabs). Sin esto, el home descargaba el catálogo
        // COMPLETO (1.3 MB, 856 productos) dos o tres veces para mostrar ~18
        // — el grueso del excedente de transferencia en Vercel.
        if ($request->filled('limit')) {
            $query->limit(min(100, max(1, (int) $request->query('limit'))));
        }

        $products = $query->get();
        $this->attachStockBatch($products);
        $this->discounts->decorate($products, $request->query('promo'));
        $this->markRestrictedPaymentForStaff($products, $request);

        return ProductResource::collection($products);
    }

    public function show(Product $product, Request $request)
    {
        $product->load(['category', 'variants', 'images']);

        // Mismo criterio que index(): sin stock en ninguna variante (o en el
        // producto simple), no es accesible para clientes — ni por link directo.
        if (! $request->user('sanctum')?->isStaff()) {
            $hasStock = $product->variants->isNotEmpty()
                ? $product->variants->contains(fn ($v) => $v->stock > 0)
                : $product->stock > 0;
            abort_if(! $hasStock || $product->hidden, 404);
        }

        $this->attachStock($product);
        $this->discounts->decorate([$product], $request->query('promo'));

        // La ficha oculta el "precio con transferencia" en productos de Oro
        // (no llevan ese descuento). Solo se calcula acá, no en los listados.
        $product->restricted_payment = in_array($product->category_id, Category::restrictedPaymentCategoryIds(), true);

        return new ProductResource($product);
    }

    /**
     * Variantes más usadas, agrupadas por tipo (material, talle, etc.), para
     * reutilizar al cargar productos en serie. Se DERIVAN del catálogo real:
     * cuanto más se usa un valor, más arriba aparece. No requiere tabla aparte.
     */
    /**
     * Materiales disponibles para el filtro de /tienda, derivados del
     * catálogo real. Antes el frontend descargaba TODOS los productos
     * (1.3 MB) en cada carga de la tienda sólo para juntar esta lista.
     */
    public function materials()
    {
        $fromVariants = ProductVariant::query()
            ->where('type', 'material')
            ->whereNotNull('value')
            ->where('value', '!=', '')
            ->whereHas('product', fn ($q) => $q->where('active', true))
            ->distinct()
            ->pluck('value');

        $fromSpecs = Product::query()
            ->where('active', true)
            ->whereNotNull('specs->material')
            ->pluck('specs')
            ->map(fn ($s) => is_array($s) ? ($s['material'] ?? null) : null)
            ->filter();

        return response()->json(
            $fromVariants->merge($fromSpecs)->unique()->sort()->values()
        );
    }

    public function variantSuggestions()
    {
        $rows = \App\Models\ProductVariant::query()
            ->selectRaw('type, value, COUNT(*) as uses')
            ->whereNotNull('value')
            ->where('value', '!=', '')
            ->groupBy('type', 'value')
            ->orderByDesc('uses')
            ->get();

        $grouped = $rows->groupBy('type')->map(
            fn ($items) => $items->map(fn ($r) => [
                'value' => $r->value,
                'uses' => (int) $r->uses,
            ])->values()
        );

        return response()->json($grouped);
    }

    /** Búsqueda por código de barras (scanner del POS / inventario). */
    /**
     * Marca los productos de Oro (pago restringido, sin descuento por transferencia) solo para el
     * panel: el POS lo necesita para mostrar el mismo total que registra el servidor. Al público
     * no se le agrega, para no cambiar el listado que se cachea.
     */
    private function markRestrictedPaymentForStaff($products, Request $request): void
    {
        if (! $request->user('sanctum')?->isStaff()) {
            return;
        }
        $ids = Category::restrictedPaymentCategoryIds();
        foreach ($products as $p) {
            $p->restricted_payment = in_array($p->category_id, $ids, true);
        }
    }

    public function lookup(Request $request)
    {
        $barcode = $request->query('barcode');

        $product = Product::with(['category', 'variants', 'images'])
            ->where('barcode', $barcode)
            ->orWhereHas('variants', fn ($v) => $v->where('barcode', $barcode))
            ->firstOrFail();

        $this->attachStock($product);
        // El POS lo usa para calcular el descuento por transferencia igual que el servidor (Oro no lleva).
        $product->restricted_payment = in_array($product->category_id, Category::restrictedPaymentCategoryIds(), true);

        // Si el código escaneado es el de una variante puntual (no el del
        // producto), lo indicamos aparte: el POS agrega esa variante directo
        // al ticket sin pedirle al cajero que la elija de nuevo.
        // ->resolve() evita el wrapper "data" (acá la respuesta va sin envolver,
        // igual que el resto de los endpoints de producto).
        $matchedVariant = $product->variants->firstWhere('barcode', $barcode);

        return response()->json([
            ...(new ProductResource($product))->resolve($request),
            'matchedVariantId' => $matchedVariant ? (string) $matchedVariant->id : null,
        ]);
    }

    public function store(StoreProductRequest $request, CreateProductAction $action)
    {
        $product = $action->execute($request->validated(), $request->user()->id);
        $this->attachStock($product);
        RevalidateFrontend::product($product->slug);

        return (new ProductResource($product))->response()->setStatusCode(201);
    }

    public function update(UpdateProductRequest $request, Product $product, UpdateProductAction $action)
    {
        $product = $action->execute($product, $request->validated());
        $this->attachStock($product);
        RevalidateFrontend::product($product->slug);

        return new ProductResource($product);
    }

    public function destroy(Product $product)
    {
        // Archivado: se oculta del catálogo, no se borra (preserva historial/stock).
        $product->update(['active' => false]);
        RevalidateFrontend::product($product->slug);

        return response()->noContent();
    }

    /**
     * Guarda los dos datos manuales del módulo de Etiquetas (ej. referencia
     * de proveedor y peso/multiplicador) en el producto o, si se manda
     * variant_id, en esa variante puntual — para no tener que recargarlos
     * cada vez que se generan etiquetas nuevas.
     */
    public function updateLabelInfo(Request $request, Product $product)
    {
        $data = $request->validate([
            'variant_id'   => ['nullable', 'integer'],
            'label_ref'    => ['nullable', 'string', 'max:60'],
            'label_weight' => ['nullable', 'string', 'max:60'],
        ]);

        $target = $data['variant_id'] ?? null
            ? ProductVariant::where('product_id', $product->id)->findOrFail($data['variant_id'])
            : $product;

        $target->update([
            'label_ref'    => $data['label_ref'] ?? null,
            'label_weight' => $data['label_weight'] ?? null,
        ]);

        return response()->json([
            'labelRef'    => $target->label_ref,
            'labelWeight' => $target->label_weight,
        ]);
    }

    /**
     * Ids de anillos/alianzas que tienen en stock el talle pedido. Los talles están cargados
     * de varias formas ("14", "Talle 14", "TALLE 14", "N°14", "7,5"), a veces como tipo
     * "material": se normalizan en PHP en vez de comparar el texto tal cual en SQL.
     *
     * @return array<int,int>
     */
    private function productIdsWithRingSize(string $talle): array
    {
        $wanted = self::normalizeSize($talle);
        if ($wanted === '') {
            return [];
        }

        $ringCategoryIds = \App\Models\Category::where('slug', 'like', 'anillos%')
            ->orWhere('slug', 'alianzas')
            ->pluck('slug')
            ->flatMap(fn (string $slug) => \App\Models\Category::idsIncludingDescendants($slug))
            ->unique()
            ->all();

        return ProductVariant::query()
            ->whereIn('type', ['talle', 'material'])
            ->where('stock', '>', 0)
            ->whereHas('product', fn ($q) => $q->whereIn('category_id', $ringCategoryIds))
            ->get(['product_id', 'label', 'value'])
            ->filter(fn ($v) => self::normalizeSize($v->value ?: $v->label) === $wanted
                || self::normalizeSize($v->label) === $wanted)
            ->pluck('product_id')
            ->unique()
            ->values()
            ->all();
    }

    /** "Talle 14" / "N°14" / " 14 " → "14"; "7.5" → "7,5". Vacío si no es un número. */
    private static function normalizeSize(?string $raw): string
    {
        $s = mb_strtolower(trim((string) $raw));
        $s = preg_replace('/^(talle|n\s*[°º.]?)\s*/u', '', $s);
        $s = str_replace('.', ',', trim($s));

        return preg_match('/^\d+(,\d+)?$/', $s) ? $s : '';
    }

    /**
     * Filtra productos sin stock real (columna directa, sin descontar
     * reservas de carrito — eso es un estado temporario, no "no hay más").
     * Un producto con variantes se considera con stock si CUALQUIERA de
     * ellas tiene stock > 0; uno sin variantes, si su propio stock > 0.
     */
    private function hideOutOfStock($query): void
    {
        $query->where(function ($q) {
            $q->whereHas('variants', fn ($v) => $v->where('stock', '>', 0))
                ->orWhere(function ($q2) {
                    $q2->whereDoesntHave('variants')->where('stock', '>', 0);
                });
        });
    }

    /**
     * Igual que attachStock() pero para muchos productos a la vez: una consulta de reservas en
     * total en vez de 2-4 por producto (el listado del panel hacía 6.000+ consultas por pedido).
     */
    private function attachStockBatch(\Illuminate\Support\Collection $products): void
    {
        $availability = $this->inventory->availabilityFor($products);

        foreach ($products as $product) {
            $a = $availability[$product->id];
            $product->stock_total = $a['total'];
            $product->variants->each(function ($variant) use ($a) {
                $variant->stock = $a['byVariant'][$variant->id] ?? 0;
            });
        }
    }

    /** Inyecta stock disponible (columna directa menos reservas de carrito) en el modelo. */
    private function attachStock(Product $product): void
    {
        $byVariant = $this->inventory->stockByVariant($product->id);

        if ($product->variants->isNotEmpty()) {
            // Stock total del producto = suma de variantes disponibles.
            $product->stock_total = array_sum($byVariant);
        } else {
            $product->stock_total = $this->inventory->currentStock($product->id);
        }

        $product->variants->each(function ($variant) use ($byVariant) {
            $variant->stock = $byVariant[$variant->id] ?? 0;
        });
    }
}
