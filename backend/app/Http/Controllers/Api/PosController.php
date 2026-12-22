<?php

namespace App\Http\Controllers\Api;

use App\Actions\Sales\CreateManualSaleAction;
use App\Actions\Sales\CreateSaleAction;
use App\Actions\Sales\AddItemToSaleAction;
use App\Actions\Sales\EditSaleAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreManualSaleRequest;
use App\Http\Requests\StoreSaleRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\Payments\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PosController extends Controller
{
    /**
     * Venta presencial (staff). Canal local; descuenta el mismo stock unificado.
     *
     * Métodos de pago en POS:
     *  - efectivo → pagado inmediatamente (dinero en mano).
     *  - tarjeta → pagado inmediatamente (se cobra con posnet física; el botón solo segmenta la venta).
     *  - transferencia → orden pendiente, se muestra alias para que el cliente transfiera.
     *
     * Los ingresos quedan separados porque cada Order tiene channel='local' y
     * payment_method diferente. El reporte de ingresos agrupa por ambos campos.
     */
    public function store(StoreSaleRequest $request, CreateSaleAction $action, PaymentService $payments)
    {
        $data  = [...$request->validated(), 'channel' => 'local'];
        $order = $action->execute($data, $request->user()->id);

        $payment = match ($order->payment_method) {
            'transferencia' => $payments->getTransferInfo(),
            default         => null, // efectivo/tarjeta: ya está pagado
        };

        // Comprobante al cliente si está vinculado (sin avisar al admin: la venta la hace él).
        $transfer = $order->payment_method === 'transferencia' ? ($payment ?? []) : [];
        \App\Support\Mailer::orderPlaced($order, $transfer, notifyAdmin: false);

        return response()->json([
            'order'   => new OrderResource($order),
            'payment' => $payment,
        ], 201);
    }

    /**
     * Venta manual: cobro libre (descripción + monto + medio de pago) de algo
     * que no está cargado como producto. Queda como venta presencial pagada,
     * así que suma al resumen del día y a la caja abierta; no toca stock.
     */
    public function storeManual(StoreManualSaleRequest $request, CreateManualSaleAction $action)
    {
        $order = $action->execute($request->validated(), $request->user()->id);

        return response()->json(['order' => new OrderResource($order)], 201);
    }

    /** Admin confirma que llegó la transferencia de una venta POS. */
    public function confirmTransfer(Request $request, Order $order, PaymentService $payments)
    {
        abort_if($order->channel?->value !== 'local', 403, 'Solo para ventas POS.');

        $request->validate(['notes' => ['nullable', 'string', 'max:500']]);
        $payments->confirmTransferPayment($order, $request->notes);

        \App\Support\Mailer::orderPaid($order->fresh(['customer', 'items']));

        return new OrderResource($order->fresh(['customer', 'items']));
    }

    /**
     * Corrige medio de pago y/o monto de una venta presencial ya cargada
     * (ej. el cajero tocó "efectivo" en vez de "tarjeta", o tipeó mal el
     * total). No requiere cerrar ni reabrir caja — el resumen del día y el
     * historial de cajas se calculan en vivo, así que el cambio se refleja
     * solo. No toca los productos vendidos ni el stock, solo cómo quedó
     * registrado el cobro.
     */
    public function editSale(Request $request, Order $order, EditSaleAction $action)
    {
        abort_if($order->channel?->value !== 'local', 403, 'Solo se pueden editar ventas presenciales.');

        $data = $request->validate([
            'payment_method' => ['sometimes', Rule::in(['efectivo', 'tarjeta', 'transferencia'])],
            'total' => ['sometimes', 'integer', 'min:0'],
        ]);

        $order = $action->execute($order, $data['payment_method'] ?? null, $data['total'] ?? null);

        return new OrderResource($order);
    }

    /**
     * Agrega un artículo cargado a mano a una venta presencial ya cobrada (nombre, precio,
     * descuento y medio de pago). Queda colgado de la venta original; ver AddItemToSaleAction.
     */
    public function addItem(Request $request, string $number, AddItemToSaleAction $action)
    {
        // Por número (ej. PJ-000123): así se puede tipear el de una venta de otro día.
        $order = Order::where('number', strtoupper(trim($number)))->first();
        abort_if(! $order, 404, 'No encontramos una venta con ese número.');

        $data = $request->validate([
            'name'           => ['required', 'string', 'max:160'],
            'price'          => ['required', 'integer', 'min:1', 'max:100000000'],
            'discount_type'  => ['nullable', Rule::in(['percent', 'fixed'])],
            'discount_value' => ['nullable', 'integer', 'min:0'],
            'payment_method' => ['required', Rule::in(['efectivo', 'tarjeta', 'transferencia'])],
        ], [
            'name.required'           => 'Poné el nombre del artículo.',
            'price.required'          => 'Poné el precio del artículo.',
            'price.min'               => 'El precio tiene que ser mayor a 0.',
            'payment_method.required' => 'Elegí el medio de pago.',
        ]);

        $added = $action->execute($order, $data, $request->user()->id);

        return response()->json(['order' => new OrderResource($added)], 201);
    }

    /** Resumen de ingresos POS del día (para la pantalla del cajero). */
    public function dailySummary()
    {
        // "Hoy" = el día argentino. Laravel y la base trabajan en UTC: con today() el resumen
        // se reiniciaba a las 21:00 de Argentina, media hora antes de que cierre el local.
        $from = now(\App\Models\CashRegister::TZ)->startOfDay()->setTimezone(config('app.timezone'));

        $rows = Order::query()
            ->where('channel', 'local')
            ->whereIn('status', ['pagado', 'entregado'])
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $from->copy()->addDay())
            ->selectRaw("payment_method, SUM(kind = 'venta') as count, SUM(total) as total")
            ->groupBy('payment_method')
            ->get()
            ->keyBy('payment_method');

        return response()->json([
            'efectivo'      => ['count' => (int) ($rows['efectivo']->count ?? 0),      'total' => (int) ($rows['efectivo']->total ?? 0)],
            'transferencia' => ['count' => (int) ($rows['transferencia']->count ?? 0), 'total' => (int) ($rows['transferencia']->total ?? 0)],
            'tarjeta'       => ['count' => (int) ($rows['tarjeta']->count ?? 0),       'total' => (int) ($rows['tarjeta']->total ?? 0)],
        ]);
    }
}
