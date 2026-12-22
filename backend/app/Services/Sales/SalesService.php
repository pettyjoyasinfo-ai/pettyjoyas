<?php

namespace App\Services\Sales;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SiteSetting;
use App\Services\Inventory\InventoryService;
use App\Support\RevalidateFrontend;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesService
{
    /** Únicos métodos de pago admitidos para pedidos con productos de categorías restringidas (ej. "Oro"). */
    public const RESTRICTED_PAYMENT_METHODS = ['efectivo', 'transferencia'];

    public function __construct(private InventoryService $inventory) {}

    /** ¿Alguno de estos productos pertenece a una categoría con pago restringido (ej. "Oro")? */
    public function hasRestrictedPaymentProduct(array $productIds): bool
    {
        $categoryIds = Category::restrictedPaymentCategoryIds();
        if (empty($categoryIds) || empty($productIds)) {
            return false;
        }

        return Product::whereIn('id', $productIds)->whereIn('category_id', $categoryIds)->exists();
    }

    /**
     * Resuelve los ítems a partir de [{product_id, product_variant_id?, quantity}],
     * calculando precio unitario (precio + delta de variante) y nombre.
     *
     * @return array{lines: array<int,array>, subtotal: int}
     */
    public function resolveItems(array $items): array
    {
        $lines = [];
        $subtotal = 0;

        foreach ($items as $it) {
            $product = Product::with(['variants', 'images'])->findOrFail($it['product_id']);
            $variant = isset($it['product_variant_id'])
                ? $product->variants->firstWhere('id', $it['product_variant_id'])
                : null;

            $unit = $product->price + ($variant->price_delta ?? 0);
            $qty = (int) $it['quantity'];
            $subtotal += $unit * $qty;

            // Se guarda "de recuerdo" en el pedido (igual que name/unit_price) —
            // así el pedido sigue mostrando la foto correcta aunque el producto
            // después cambie de imagen o se borre.
            $image = $variant?->image_url
                ?? $product->images->sortBy('position')->first()?->url;

            $lines[] = [
                'product' => $product,
                'variant' => $variant,
                'name' => $product->name,
                'variant_label' => $variant?->label,
                'image' => $image,
                'unit_price' => $unit,
                'quantity' => $qty,
            ];
        }

        return ['lines' => $lines, 'subtotal' => $subtotal];
    }

    /** Máximo de artículos sin cargar por venta (es un atajo, no un catálogo paralelo). */
    public const MAX_MANUAL_ITEMS = 20;

    /**
     * Artículos "sin cargar" del POS (pedido de Rebe): algo que no está en el catálogo y se
     * vende junto con productos escaneados, en la misma venta. Se escriben a mano
     * (nombre + precio + descuento opcional), no tocan stock y no llevan cupón ni descuento
     * por transferencia: el precio y el descuento son los que pone la vendedora.
     *
     * Se valida acá y no solo en el Form Request porque las ventas guardadas offline llegan
     * por /sync/events directo a CreateSaleAction.
     *
     * @param  array<int, array{name?: mixed, price?: mixed, discount_type?: mixed, discount_value?: mixed}>  $items
     * @return array{lines: array<int, array{name: string, price: int, discount: int}>, subtotal: int, discount: int}
     */
    public function resolveManualItems(array $items): array
    {
        if (count($items) > self::MAX_MANUAL_ITEMS) {
            throw ValidationException::withMessages(['manual_items' => 'Demasiados artículos sin cargar en una sola venta.']);
        }

        $lines = [];
        $subtotal = 0;
        $discount = 0;

        foreach (array_values($items) as $i => $it) {
            $name = trim((string) ($it['name'] ?? ''));
            $price = filter_var($it['price'] ?? null, FILTER_VALIDATE_INT);
            if ($name === '' || mb_strlen($name) > 160) {
                throw ValidationException::withMessages(["manual_items.$i.name" => 'Cada artículo sin cargar necesita un nombre (hasta 160 letras).']);
            }
            if ($price === false || $price < 1 || $price > 100000000) {
                throw ValidationException::withMessages(["manual_items.$i.price" => "El precio de \"$name\" no es válido."]);
            }

            $type = $it['discount_type'] ?? null;
            if ($type !== null && ! in_array($type, ['percent', 'fixed'], true)) {
                throw ValidationException::withMessages(["manual_items.$i.discount_type" => 'Tipo de descuento no válido.']);
            }
            $value = filter_var($it['discount_value'] ?? 0, FILTER_VALIDATE_INT);
            if ($value === false || $value < 0) {
                throw ValidationException::withMessages(["manual_items.$i.discount_value" => "El descuento de \"$name\" no es válido."]);
            }

            $lineDiscount = $this->manualDiscount($price, $type, $value, "manual_items.$i.discount_value");
            $lines[] = ['name' => $name, 'price' => $price, 'discount' => $lineDiscount];
            $subtotal += $price;
            $discount += $lineDiscount;
        }

        return ['lines' => $lines, 'subtotal' => $subtotal, 'discount' => $discount];
    }

    /** Descuento en pesos de un artículo cargado a mano: % del precio o monto fijo, nunca más que el precio. */
    public function manualDiscount(int $price, ?string $type, int $value, string $field = 'discount_value'): int
    {
        if ($value <= 0 || ! $type) {
            return 0;
        }

        if ($type === 'percent') {
            if ($value > 100) {
                throw ValidationException::withMessages([$field => 'El descuento no puede pasar de 100%.']);
            }

            return (int) round($price * $value / 100);
        }

        if ($value > $price) {
            throw ValidationException::withMessages([$field => 'El descuento no puede ser mayor que el precio.']);
        }

        return $value;
    }

    /** Verifica stock disponible para todas las líneas. Lanza si falta. */
    /**
     * $excludeCartId: el carrito propio del comprador (si lo tiene) — sin
     * esto, la reserva que él mismo hizo al agregar el producto a SU carrito
     * se restaba de la disponibilidad y podía dar "stock insuficiente" sobre
     * el mismísimo producto que está por comprar.
     */
    public function assertStock(array $lines, ?int $excludeCartId = null): void
    {
        foreach ($lines as $line) {
            $available = $this->inventory->currentStock(
                $line['product']->id,
                $line['variant']->id ?? null,
                $excludeCartId,
            );
            if ($available < $line['quantity']) {
                abort(422, "Stock insuficiente de {$line['name']} (disponible: {$available}).");
            }
        }
    }

    /**
     * El envío ya no se cobra automático en el checkout: el costo real se
     * coordina aparte con el cliente (WhatsApp/email) cuando corresponde.
     */
    public function shippingCost(string $channel, ?string $method, int $subtotalAfterDiscount): int
    {
        return 0;
    }

    /**
     * Base sobre la que corre el descuento por transferencia: el subtotal ya
     * con el cupón aplicado, SIN los productos de categorías con pago
     * restringido (ej. "Oro"), que nunca llevan este descuento. El cupón se
     * reparte en proporción, igual que en el frontend (cart/totals.ts).
     *
     * @param  array<int,array>  $lines  líneas de resolveItems()
     */
    public function transferDiscountBase(array $lines, int $subtotal, int $couponDiscount): int
    {
        if ($subtotal <= 0) {
            return 0;
        }

        $restrictedIds = Category::restrictedPaymentCategoryIds();
        $eligible = 0;
        foreach ($lines as $line) {
            if (! in_array($line['product']->category_id, $restrictedIds, true)) {
                $eligible += $line['unit_price'] * $line['quantity'];
            }
        }

        return (int) round($eligible * ($subtotal - $couponDiscount) / $subtotal);
    }

    /**
     * Descuento adicional por pagar con transferencia (config de
     * /admin/configuracion → Métodos de pago). Se calcula sobre la base que
     * arma transferDiscountBase() (cupón aplicado y sin productos de Oro),
     * para no descontar dos veces sobre el bruto.
     */
    public function transferDiscount(?string $paymentMethod, int $subtotalAfterCoupon): int
    {
        if ($paymentMethod !== 'transferencia') {
            return 0;
        }

        $pct = (int) (SiteSetting::allWithDefaults()['payment']['descuento_transferencia'] ?? 0);

        return $pct > 0 ? (int) round($subtotalAfterCoupon * $pct / 100) : 0;
    }

    public function couponDiscount(?string $code, int $subtotal): array
    {
        if (! $code) {
            return ['coupon' => null, 'discount' => 0];
        }

        $coupon = Coupon::whereRaw('UPPER(code) = ?', [strtoupper($code)])->first();
        if (! $coupon || ! $coupon->isUsable()) {
            return ['coupon' => null, 'discount' => 0];
        }

        return ['coupon' => $coupon, 'discount' => $coupon->discountFor($subtotal)];
    }

    public function generateNumber(int $orderId): string
    {
        return 'PJ-'.str_pad((string) $orderId, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Repone al inventario el stock de una orden (al cancelarla o si el pago
     * fue rechazado). El stock se descuenta al crear la orden, así que reponer
     * sólo corresponde una vez: el caller debe garantizar que la orden no estaba
     * ya cancelada (ver OrderController::updateStatus y el webhook de MP).
     */
    public function restockOrder(Order $order): void
    {
        // MercadoPago que nunca llegó a pagarse: el stock no se había
        // descontado todavía (ver CreateSaleAction/markOrderPaid), así que
        // no hay nada que reponer acá — reponerlo inflaría el stock real.
        if ($order->payment_method === 'mercadopago' && $order->payment_status !== 'aprobado') {
            return;
        }

        DB::transaction(function () use ($order) {
            foreach ($order->items as $item) {
                if ($item->product_variant_id) {
                    ProductVariant::where('id', $item->product_variant_id)
                        ->increment('stock', abs((int) $item->quantity));
                } elseif ($item->product_id) {
                    Product::where('id', $item->product_id)
                        ->increment('stock', abs((int) $item->quantity));
                }
            }
        });

        RevalidateFrontend::restocked($order->items->pluck('product_id')->all());
    }
}
