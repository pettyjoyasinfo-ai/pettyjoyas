<?php

namespace App\Actions\Sales;

use App\Models\Order;
use App\Services\Sales\SalesService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Agrega un artículo a una venta presencial que ya se cobró (pedido de Rebe, mejoras de
 * caja parte 3): el cliente se llevó algo más, o un artículo no se cargó al cobrar.
 *
 * Se carga a mano (nombre, precio, descuento y medio de pago), sin buscarlo en el
 * catálogo, así que NO toca stock. Se guarda como un pedido aparte con kind="agregado"
 * colgado de la venta original (parent_order_id):
 *  - lo cobrado suma a la caja en SU medio de pago (puede ser distinto al de la venta);
 *  - no cuenta como una venta más (los conteos solo cuentan kind = venta);
 *  - la venta original no se modifica: queda el registro de qué se cobró y cuándo.
 */
class AddItemToSaleAction
{
    public function __construct(private SalesService $sales) {}

    /**
     * @param  array{name: string, price: int, discount_type?: ?string, discount_value?: ?int, payment_method: string}  $data
     */
    public function execute(Order $original, array $data, int $userId): Order
    {
        // Si eligieron un agregado, se cuelga de la venta original de ese agregado.
        if ($original->kind === 'agregado' && $original->parent_order_id) {
            $original = $original->parent()->firstOrFail();
        }

        if ($original->channel?->value !== 'local' || ($original->kind ?? 'venta') !== 'venta') {
            throw ValidationException::withMessages(['order' => 'Solo se puede agregar a una venta presencial.']);
        }
        if (! in_array($original->status?->value, ['pagado', 'entregado'], true)) {
            throw ValidationException::withMessages(['order' => 'La venta no está cobrada.']);
        }

        $price = (int) $data['price'];
        $discount = $this->discount($price, $data['discount_type'] ?? null, (int) ($data['discount_value'] ?? 0));
        $total = $price - $discount;
        $method = $data['payment_method'];
        $name = trim($data['name']);

        return DB::transaction(function () use ($original, $price, $discount, $total, $method, $name, $userId) {
            $order = Order::create([
                'number' => 'TMP',
                'channel' => 'local',
                'kind' => 'agregado',
                'parent_order_id' => $original->id,
                'customer_id' => $original->customer_id,
                'user_id' => $userId,
                'status' => 'pagado',
                'payment_method' => $method,
                'payment_status' => 'aprobado',
                'shipping_method' => null,
                'subtotal' => $price,
                'discount' => $discount,
                'shipping_cost' => 0,
                'total' => $total,
                'coupon_code' => null,
                'address' => null,
                'notes' => "Agregado a la venta {$original->number}",
            ]);
            $order->update(['number' => $this->sales->generateNumber($order->id)]);

            $order->items()->create([
                'product_id' => null,
                'product_variant_id' => null,
                'name' => $name,
                'variant_label' => null,
                'image' => null,
                'unit_price' => $price,
                'quantity' => 1,
            ]);

            $order->payments()->create([
                'provider' => $method,
                'status' => 'aprobado',
                'amount' => $total,
            ]);

            return $order->load(['items', 'customer', 'payments', 'parent']);
        });
    }

    /** Descuento en pesos: porcentaje del precio o monto fijo, nunca más que el precio. */
    private function discount(int $price, ?string $type, int $value): int
    {
        if ($value <= 0 || ! $type) {
            return 0;
        }

        if ($type === 'percent') {
            if ($value > 100) {
                throw ValidationException::withMessages(['discount_value' => 'El descuento no puede pasar de 100%.']);
            }

            return (int) round($price * $value / 100);
        }

        if ($value > $price) {
            throw ValidationException::withMessages(['discount_value' => 'El descuento no puede ser mayor que el precio.']);
        }

        return $value;
    }
}
