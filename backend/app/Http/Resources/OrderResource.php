<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'number' => $this->number,
            'channel' => $this->channel?->value,
            'kind' => $this->kind ?? 'venta',
            // Artículo agregado después a otra venta: número de la venta original.
            'parentNumber' => $this->parent_order_id
                ? ($this->relationLoaded('parent') ? $this->parent?->number : $this->parent()->value('number'))
                : null,
            'status' => $this->status?->value,
            'paymentMethod' => $this->payment_method,
            'paymentStatus' => $this->payment_status,
            'shippingMethod' => $this->shipping_method,
            'subtotal' => (int) $this->subtotal,
            'discount' => (int) $this->discount,
            'shippingCost' => (int) $this->shipping_cost,
            'total' => (int) $this->total,
            'couponCode' => $this->coupon_code,
            'address' => $this->address,
            'notes' => $this->notes,
            'customer' => $this->whenLoaded('customer', fn () => $this->customer ? [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'email' => $this->customer->email,
                'phone' => $this->customer->phone,
                'document' => $this->customer->document,
                'birthday' => $this->customer->birthday?->format('d/m/Y'),
                'segment' => $this->customer->segment?->value,
                'vip' => (bool) $this->customer->vip,
                'tags' => $this->customer->tags ?? [],
                'notes' => $this->customer->notes,
                'createdAt' => $this->customer->created_at?->toDateString(),
            ] : null),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($it) => [
                'productId' => $it->product_id,
                'name' => $it->name,
                'variantLabel' => $it->variant_label,
                // Pedidos nuevos ya tienen la imagen guardada en el ítem; los
                // viejos (de antes de este campo) caen a la foto actual del
                // producto, si todavía existe.
                'image' => $it->image ?? (
                    $it->relationLoaded('product')
                        ? $it->product?->images?->sortBy('position')->first()?->url
                        : null
                ),
                'unitPrice' => (int) $it->unit_price,
                'quantity' => (int) $it->quantity,
            ])),
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
