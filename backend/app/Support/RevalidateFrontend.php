<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Avisa al frontend (Next.js) que revalide al instante ciertas páginas
 * después de guardar cambios en el admin, para no depender de la ventana de
 * caché ISR (revalidate=60) — evitaba que una edición pareciera "no se
 * guardó" o "quedó mal" cuando en realidad solo faltaba refrescar el caché.
 *
 * Nunca debe romper el flujo de negocio: cualquier fallo queda logueado y
 * se ignora (igual que Mailer::safe).
 */
class RevalidateFrontend
{
    /**
     * Revalida la ficha de un producto + la tienda + el home, e invalida las
     * etiquetas de caché de datos "products" y "categories" (una categoría
     * aparece o desaparece del menú según tenga productos activos).
     */
    public static function product(string $slug): void
    {
        self::paths(["/producto/{$slug}", '/tienda', '/'], ['products', 'categories']);
    }

    /**
     * Avisa que se vendieron estos productos. La tienda oculta lo que no tiene stock, así que
     * sin este aviso lo vendido seguía en el listado (caché de 5 min) y en su ficha (1 h).
     * Solo avisa si el producto o alguna de sus variantes quedó en 0: vaciar la caché del
     * catálogo en cada venta cargaría el hosting sin que cambie nada visible.
     */
    public static function sold(array $productIds): void
    {
        self::stockChanged($productIds, onlyIfSoldOut: true);
    }

    /** Avisa que estos productos recuperaron stock (devolución, cambio o pedido cancelado). */
    public static function restocked(array $productIds): void
    {
        self::stockChanged($productIds, onlyIfSoldOut: false);
    }

    /**
     * Corre después de enviar la respuesta (defer): no demora el cobro, y la transacción de la
     * venta ya está confirmada cuando la tienda vuelve a pedir el catálogo. Si el pedido
     * termina en error, Laravel descarta el aviso.
     */
    private static function stockChanged(array $productIds, bool $onlyIfSoldOut): void
    {
        $ids = array_values(array_unique(array_filter($productIds)));
        if (! $ids) {
            return;
        }

        defer(function () use ($ids, $onlyIfSoldOut) {
            try {
                $products = Product::with('variants')->whereIn('id', $ids)->get();
                if ($onlyIfSoldOut) {
                    $products = $products->filter(fn (Product $p) => $p->variants->isNotEmpty()
                        ? $p->variants->contains(fn ($v) => $v->stock <= 0)
                        : $p->stock <= 0);
                }
                if ($products->isEmpty()) {
                    return;
                }

                self::paths(
                    [...$products->map(fn (Product $p) => "/producto/{$p->slug}")->values()->all(), '/tienda', '/'],
                    ['products'],
                );
            } catch (\Throwable $e) {
                Log::warning('RevalidateFrontend (stock) falló: '.$e->getMessage());
            }
        });
    }

    /**
     * Revalida páginas puntuales y, opcionalmente, etiquetas de caché de datos.
     * Un frontend viejo (sin soporte de `tags`) ignora las etiquetas y revalida
     * los paths igual, así que el orden de despliegue no rompe nada.
     */
    public static function paths(array $paths, array $tags = []): void
    {
        self::send(['paths' => $paths, 'tags' => $tags]);
    }

    /**
     * Invalida etiquetas de la caché de datos de Next (ej. "categories",
     * "settings", "products") en TODAS las páginas que usan esa data.
     */
    public static function tags(array $tags): void
    {
        self::send(['tags' => $tags]);
    }

    private static function send(array $payload): void
    {
        $url = config('services.frontend.revalidate_url');
        $secret = config('services.frontend.revalidate_secret');
        $payload = array_filter($payload);
        if (! $url || ! $secret || ! $payload) {
            return;
        }

        try {
            Http::timeout(5)->post($url, ['secret' => $secret] + $payload);
        } catch (\Throwable $e) {
            Log::warning('RevalidateFrontend falló: '.$e->getMessage());
        }
    }
}
