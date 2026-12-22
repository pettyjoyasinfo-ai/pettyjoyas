"use client";

import { useState } from "react";
import { PackagePlus, X } from "lucide-react";
import { FieldLabel } from "@/components/admin/ui";
import { formatPrice } from "@/lib/utils";

/** Artículo que no está cargado en la página, sumado a mano al ticket actual. */
export type ManualTicketItem = {
  /** id local, solo para la lista del ticket */
  id: string;
  name: string;
  price: number;
  discountType: "percent" | "fixed" | null;
  discountValue: number;
  /** descuento en pesos (el backend lo vuelve a calcular con el mismo criterio) */
  discount: number;
};

/** Descuento en pesos: % del precio o monto fijo, nunca más que el precio (igual que el backend). */
export function manualDiscount(price: number, type: "percent" | "fixed" | null, value: number) {
  if (!type || value <= 0) return 0;
  return type === "percent" ? Math.round(price * Math.min(value, 100) / 100) : Math.min(value, price);
}

/**
 * Pedido de Rebe: vender en la MISMA venta un artículo que no está cargado en la página junto
 * con los que se escanean. Se escribe nombre, precio y descuento; el medio de pago es el de la
 * venta (sección Cobro). No descuenta stock.
 */
export function ManualItemModal({ onAdd, onClose }: { onAdd: (item: ManualTicketItem) => void; onClose: () => void }) {
  const [name, setName] = useState("");
  const [price, setPrice] = useState(0);
  const [discType, setDiscType] = useState<"percent" | "fixed">("percent");
  const [discValue, setDiscValue] = useState(0);

  const p = Math.round(price);
  const discount = manualDiscount(p, discType, Math.round(discValue));
  const total = Math.max(0, p - discount);
  const discInvalid = discValue > 0 && (discType === "percent" ? discValue > 100 : discValue > p);
  const canAdd = name.trim() !== "" && p >= 1 && !discInvalid;

  function add() {
    if (!canAdd) return;
    onAdd({
      id: `m-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`,
      name: name.trim(),
      price: p,
      discountType: discValue > 0 ? discType : null,
      discountValue: discValue > 0 ? Math.round(discValue) : 0,
      discount,
    });
  }

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
      <form
        onSubmit={e => { e.preventDefault(); add(); }}
        className="max-h-[92vh] w-full max-w-md overflow-y-auto rounded-2xl bg-white p-6 shadow-xl"
      >
        <div className="mb-1 flex items-center justify-between">
          <h3 className="font-display text-lg text-ink">Artículo sin cargar</h3>
          <button type="button" onClick={onClose} aria-label="Cerrar"><X className="h-4 w-4 text-muted" /></button>
        </div>
        <p className="mb-4 text-xs text-muted">
          Para algo que todavía no está en la página: se suma a este mismo ticket, junto con lo escaneado.
        </p>

        <div className="space-y-3">
          <label className="flex flex-col gap-1.5">
            <FieldLabel label="Nombre del producto" required />
            <input
              value={name}
              onChange={e => setName(e.target.value)}
              maxLength={160}
              placeholder="Ej: Aros argolla plata"
              className="w-full rounded-xl border border-line px-3.5 py-2.5 text-sm outline-none focus:border-brand"
              autoFocus
            />
          </label>
          <label className="flex flex-col gap-1.5">
            <FieldLabel label="Precio (pesos)" required />
            <div className="flex items-center gap-1.5 rounded-xl border border-line px-3.5 py-2.5 focus-within:border-brand">
              <span className="text-sm text-muted">$</span>
              <input
                type="number" min="1" step="1" inputMode="numeric"
                value={price || ""}
                onChange={e => setPrice(Number(e.target.value))}
                className="flex-1 bg-transparent text-sm outline-none"
              />
            </div>
            <span className="text-[11px] text-muted">El precio de lista, sin descuento.</span>
          </label>
          <div className="flex flex-col gap-1.5">
            <FieldLabel label="Descuento aplicado" optional />
            <div className="flex gap-2">
              <div className="flex flex-1 items-center gap-1.5 rounded-xl border border-line px-3.5 py-2.5 focus-within:border-brand">
                {discType === "fixed" && <span className="text-sm text-muted">$</span>}
                <input
                  type="number" min="0" step="1" inputMode="numeric"
                  value={discValue || ""}
                  onChange={e => setDiscValue(Number(e.target.value))}
                  placeholder="0"
                  className="flex-1 bg-transparent text-sm outline-none"
                />
                {discType === "percent" && <span className="text-sm text-muted">%</span>}
              </div>
              <div className="grid grid-cols-2 overflow-hidden rounded-xl border border-line text-xs font-medium">
                {(["percent", "fixed"] as const).map(t => (
                  <button
                    key={t}
                    type="button"
                    onClick={() => setDiscType(t)}
                    className={`px-3 ${discType === t ? "bg-brand text-white" : "text-ink hover:bg-brand-50"}`}
                  >
                    {t === "percent" ? "%" : "$"}
                  </button>
                ))}
              </div>
            </div>
            {discInvalid && (
              <span className="text-[11px] text-red-500">
                {discType === "percent" ? "No puede pasar de 100%." : "No puede ser mayor que el precio."}
              </span>
            )}
          </div>

          {p >= 1 && (
            <div className="space-y-1 rounded-xl bg-stone-50 p-3 text-xs">
              <div className="flex justify-between"><span className="text-body">Precio</span><span>{formatPrice(p)}</span></div>
              {discount > 0 && (
                <div className="flex justify-between"><span className="text-body">Descuento</span><span>− {formatPrice(discount)}</span></div>
              )}
              <div className="flex justify-between font-semibold text-ink"><span>Suma al ticket</span><span>{formatPrice(total)}</span></div>
            </div>
          )}
          <p className="text-[11px] text-muted">
            El medio de pago es el de la venta: lo elegís abajo, en <strong>Cobro</strong>, junto con el resto del ticket.
          </p>

          <button type="submit" disabled={!canAdd} className="btn-brand flex w-full items-center justify-center gap-2 py-2.5 text-sm disabled:opacity-50">
            <PackagePlus className="h-4 w-4" /> Agregar al ticket{p >= 1 ? ` · ${formatPrice(total)}` : ""}
          </button>
        </div>
      </form>
    </div>
  );
}
