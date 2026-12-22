<?php

namespace App\Http\Requests;

use App\Services\Sales\SalesService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // checkout online es público; el POS se protege por ruta
    }

    /**
     * Categorías con pago restringido (ej. "Oro"): solo efectivo o transferencia.
     * Esta misma Request también la usa el POS, que sí puede cobrar con
     * tarjeta en el local. Se distingue por la ruta (/api/pos/*, protegida por
     * auth), no por el campo `channel` del body, que el comprador controla.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->is('api/pos/*')) {
                return;
            }

            $paymentMethod = $this->input('payment_method');
            if (in_array($paymentMethod, SalesService::RESTRICTED_PAYMENT_METHODS, true)) {
                return;
            }

            $productIds = collect($this->input('items', []))->pluck('product_id')->filter()->all();
            if (! $productIds) {
                return;
            }

            if (app(SalesService::class)->hasRestrictedPaymentProduct($productIds)) {
                $validator->errors()->add(
                    'payment_method',
                    'Los productos de la categoría Oro solo se pueden pagar con efectivo o transferencia.',
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'items.required_without' => 'La venta no tiene artículos.',
            'manual_items.prohibited' => 'Los artículos sin cargar solo se usan en la venta presencial.',
            'manual_items.max' => 'Demasiados artículos sin cargar en una sola venta.',
            'manual_items.*.name.required' => 'Cada artículo sin cargar necesita un nombre.',
            'manual_items.*.price.required' => 'Cada artículo sin cargar necesita un precio.',
            'manual_items.*.price.min' => 'El precio tiene que ser de al menos $1.',
        ];
    }

    public function rules(): array
    {
        return [
            'channel' => ['nullable', Rule::in(['online', 'local'])],
            // En el POS la venta puede ser solo de artículos sin cargar (manual_items).
            'items' => ['required_without:manual_items', 'array'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.product_variant_id' => ['nullable', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            // Artículos sin cargar: solo POS (/api/pos/*). El detalle se valida en
            // SalesService::resolveManualItems, que también cubre las ventas offline.
            'manual_items' => [Rule::prohibitedIf(fn () => ! $this->is('api/pos/*')), 'nullable', 'array', 'max:'.SalesService::MAX_MANUAL_ITEMS],
            'manual_items.*.name' => ['required', 'string', 'max:160'],
            'manual_items.*.price' => ['required', 'integer', 'min:1', 'max:100000000'],
            'manual_items.*.discount_type' => ['nullable', Rule::in(['percent', 'fixed'])],
            'manual_items.*.discount_value' => ['nullable', 'integer', 'min:0'],
            // POS: descuento por transferencia opcional (tildado en la caja).
            'transfer_discount' => ['nullable', 'boolean'],
            'customer' => ['nullable', 'array'],
            'customer.name' => ['nullable', 'string', 'max:255'],
            // Sin sesión, el email es obligatorio: es lo único que permite
            // identificar al comprador invitado y vincularlo si luego se registra.
            'customer.email' => [Rule::requiredIf(fn () => ! $this->user('sanctum')), 'nullable', 'email'],
            'customer.phone' => ['nullable', 'string', 'max:30'],
            'customer.document' => ['nullable', 'string', 'max:30'],
            'coupon_code' => ['nullable', 'string'],
            'payment_method' => ['required', Rule::in(['mercadopago', 'transferencia', 'efectivo', 'tarjeta', 'tarjeta_credito'])],
            'shipping_method' => ['nullable', Rule::in(['envio', 'retiro'])],
            'address' => ['nullable', 'array'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
