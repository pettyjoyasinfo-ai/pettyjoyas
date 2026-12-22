"use client";

import { useMemo, useState } from "react";
import { Banknote, Check, CreditCard, Landmark, Loader2, Search, X } from "lucide-react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { FieldLabel } from "@/components/admin/ui";
import { adminApiFetch } from "@/lib/api/client";
import { formatPrice } from "@/lib/utils";

type PayMode = "efectivo" | "transferencia" | "tarjeta";

type Sale = {
  id: string;
  number: string;
  kind?: string;
  parentNumber?: string | null;
  paymentMethod: string;
  total: number;
  createdAt: string;
  customer?: { name: string } | null;
  items?: { name: string; quantity: number }[];
};

const TZ = "America/Argentina/Buenos_Aires";
const todayAR = () => new Intl.DateTimeFormat("en-CA", { timeZone: TZ }).format(new Date());
const hora = (iso: string) => new Date(iso).toLocaleTimeString("es-AR", { hour: "2-digit", minute: "2-digit", timeZone: TZ });
const METHOD_LABEL: Record<string, string> = { efectivo: "Efectivo", transferencia: "Transferencia", tarjeta: "Tarjeta" };

/**
 * Agregar un artículo cargado a mano a una venta ya cobrada (mejoras de caja, parte 3):
 * se elige la venta de hoy (o se tipea su número), y se carga nombre, precio, descuento y
 * medio de pago. Queda vinculado a la venta original y suma a la caja en ese medio de pago,
 * sin contarse como una venta nueva ni tocar stock.
 */
export function AddToSaleModal({ onClose }: { onClose: () => void }) {
  const qc = useQueryClient();
  const [selected, setSelected] = useState<{ number: string; label: string } | null>(null);
  const [search, setSearch] = useState("");

  const [name, setName] = useState("");
  const [price, setPrice] = useState(0);
  const [discType, setDiscType] = useState<"percent" | "fixed">("percent");
  const [discValue, setDiscValue] = useState(0);
  const [method, setMethod] = useState<PayMode>("efectivo");
  const [error, setError] = useState("");
  const [done, setDone] = useState<{ number: string; parent: string; total: number; method: PayMode } | null>(null);

  const { data: sales = [], isLoading } = useQuery<Sale[]>({
    queryKey: ["pos", "add-to-sale", "today"],
    queryFn: async () => {
      const r = await adminApiFetch<{ data: Sale[] } | Sale[]>(`/pos/cash-register/days/${todayAR()}/sales`);
      return Array.isArray(r) ? r : r.data;
    },
    staleTime: 5_000,
  });

  // Solo ventas (no cambios ni agregados); se muestran los agregados que ya tiene cada una.
  const ventas = useMemo(() => sales.filter(s => (s.kind ?? "venta") === "venta"), [sales]);
  const addedTo = useMemo(() => {
    const m: Record<string, Sale[]> = {};
    for (const s of sales) if (s.kind === "agregado" && s.parentNumber) (m[s.parentNumber] ??= []).push(s);
    return m;
  }, [sales]);

  const q = search.trim().toLowerCase();
  const filtered = q
    ? ventas.filter(s =>
        s.number.toLowerCase().includes(q) ||
        s.customer?.name?.toLowerCase().includes(q) ||
        s.items?.some(i => i.name.toLowerCase().includes(q)))
    : ventas;
  const typedNumber = /^[a-z]{2}-?\d{3,}$/i.test(search.trim()) && !ventas.some(s => s.number.toLowerCase() === q)
    ? search.trim().toUpperCase()
    : null;

  const discount = discValue > 0
    ? discType === "percent" ? Math.round(price * Math.min(discValue, 100) / 100) : Math.min(discValue, price)
    : 0;
  const total = Math.max(0, Math.round(price) - discount);
  const discInvalid = discValue > 0 && (discType === "percent" ? discValue > 100 : discValue > price);

  const save = useMutation({
    mutationFn: () =>
      adminApiFetch<{ order: { number: string; total: number; parentNumber: string } }>(
        `/pos/sales/${encodeURIComponent(selected!.number)}/add-item`,
        {
          method: "POST",
          body: JSON.stringify({
            name: name.trim(),
            price: Math.round(price),
            discount_type: discValue > 0 ? discType : null,
            discount_value: discValue > 0 ? Math.round(discValue) : null,
            payment_method: method,
          }),
        },
      ),
    onSuccess: res => {
      setDone({ number: res.order.number, parent: res.order.parentNumber, total: res.order.total, method });
      setError("");
      void qc.invalidateQueries({ queryKey: ["pos"] });
    },
    onError: (e: Error) => setError(e.message || "No se pudo agregar. Probá de nuevo."),
  });

  function resetItem() {
    setName(""); setPrice(0); setDiscValue(0); setDiscType("percent"); setMethod("efectivo"); setError(""); setDone(null);
  }

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
      <div className="max-h-[92vh] w-full max-w-md overflow-y-auto rounded-2xl bg-white p-6 shadow-xl">
        <div className="mb-4 flex items-center justify-between">
          <h3 className="font-display text-lg text-ink">Agregar artículo a una venta</h3>
          <button onClick={onClose} aria-label="Cerrar"><X className="h-4 w-4 text-muted" /></button>
        </div>

        {done ? (
          <div className="py-4 text-center">
            <div className="mx-auto mb-3 grid h-12 w-12 place-items-center rounded-2xl bg-green-50">
              <Check className="h-6 w-6 text-green-600" />
            </div>
            <p className="font-semibold text-ink">Agregado a la venta {done.parent}</p>
            <p className="mt-1 text-sm text-muted">
              {formatPrice(done.total)} · {METHOD_LABEL[done.method]} · comprobante {done.number}
            </p>
            <div className="mt-4 flex gap-2">
              <button onClick={resetItem} className="flex-1 rounded-xl border border-line py-2.5 text-sm text-ink hover:border-brand hover:text-brand">
                Agregar otro
              </button>
              <button onClick={onClose} className="btn-brand flex-1 py-2.5 text-sm">Listo</button>
            </div>
          </div>
        ) : !selected ? (
          <div className="space-y-3">
            <p className="text-xs text-muted">Elegí la venta a la que le querés sumar un artículo.</p>
            <div className="flex items-center gap-2 rounded-xl border border-line px-3.5 py-2.5 focus-within:border-brand">
              <Search className="h-4 w-4 text-muted" />
              <input
                value={search}
                onChange={e => setSearch(e.target.value)}
                placeholder="Número de venta, cliente o producto"
                className="flex-1 bg-transparent text-sm outline-none"
                autoFocus
              />
            </div>
            {typedNumber && (
              <button
                onClick={() => setSelected({ number: typedNumber, label: `Venta ${typedNumber}` })}
                className="w-full rounded-xl border border-dashed border-brand px-3.5 py-2.5 text-left text-sm text-brand hover:bg-brand-50"
              >
                Usar la venta {typedNumber} (de otro día)
              </button>
            )}
            {isLoading ? (
              <p className="py-6 text-center text-sm text-muted"><Loader2 className="inline h-4 w-4 animate-spin" /></p>
            ) : filtered.length === 0 ? (
              <p className="py-6 text-center text-sm text-muted">
                {ventas.length === 0 ? "Hoy todavía no hay ventas en la caja." : "No hay ventas de hoy que coincidan."}
              </p>
            ) : (
              <ul className="max-h-80 divide-y divide-line overflow-y-auto rounded-xl border border-line">
                {filtered.map(s => {
                  const items = s.items?.map(i => (i.quantity > 1 ? `${i.quantity}× ${i.name}` : i.name)).join(", ") ?? "";
                  const extras = addedTo[s.number] ?? [];
                  return (
                    <li key={s.id}>
                      <button
                        onClick={() => setSelected({ number: s.number, label: `${s.number} · ${hora(s.createdAt)} · ${formatPrice(s.total)}` })}
                        className="w-full px-3.5 py-2.5 text-left hover:bg-brand-50"
                      >
                        <span className="flex items-center justify-between gap-2 text-sm">
                          <span className="font-mono text-ink">{s.number}</span>
                          <span className="font-medium text-ink">{formatPrice(s.total)}</span>
                        </span>
                        <span className="block truncate text-xs text-muted">
                          {hora(s.createdAt)} · {METHOD_LABEL[s.paymentMethod] ?? s.paymentMethod}
                          {s.customer?.name ? ` · ${s.customer.name}` : ""}{items ? ` · ${items}` : ""}
                        </span>
                        {extras.length > 0 && (
                          <span className="block text-[11px] text-brand">
                            Ya tiene {extras.length} {extras.length === 1 ? "artículo agregado" : "artículos agregados"}
                          </span>
                        )}
                      </button>
                    </li>
                  );
                })}
              </ul>
            )}
          </div>
        ) : (
          <div className="space-y-3">
            <div className="flex items-center justify-between gap-2 rounded-xl bg-stone-50 px-3.5 py-2.5 text-xs">
              <span className="text-body">Venta: <strong className="text-ink">{selected.label}</strong></span>
              <button onClick={() => { setSelected(null); setError(""); }} className="font-medium text-brand hover:underline">Cambiar</button>
            </div>
            <label className="flex flex-col gap-1.5">
              <FieldLabel label="Nombre del producto" required />
              <input
                value={name}
                onChange={e => { setName(e.target.value); setError(""); }}
                maxLength={160}
                placeholder="Ej: Aros argolla plata"
                className="w-full rounded-xl border border-line px-3.5 py-2.5 text-sm outline-none focus:border-brand"
                autoFocus
              />
            </label>
            <label className="flex flex-col gap-1.5">
              <FieldLabel label="Precio del artículo (pesos)" required />
              <div className="flex items-center gap-1.5 rounded-xl border border-line px-3.5 py-2.5 focus-within:border-brand">
                <span className="text-sm text-muted">$</span>
                <input
                  type="number" min="1" step="1" inputMode="numeric"
                  value={price || ""}
                  onChange={e => { setPrice(Number(e.target.value)); setError(""); }}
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
                    onChange={e => { setDiscValue(Number(e.target.value)); setError(""); }}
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
            <div className="flex flex-col gap-1.5">
              <FieldLabel label="Medio de pago" required />
              <div className="grid grid-cols-3 gap-2">
                {([
                  { key: "efectivo", label: "Efectivo", Icon: Banknote },
                  { key: "tarjeta", label: "Tarjeta", Icon: CreditCard },
                  { key: "transferencia", label: "Transfer.", Icon: Landmark },
                ] as const).map(({ key, label, Icon }) => (
                  <button
                    key={key}
                    type="button"
                    onClick={() => setMethod(key)}
                    className={`flex flex-col items-center gap-1 rounded-xl border py-2.5 text-xs font-medium transition ${
                      method === key ? "border-brand bg-brand-50 text-brand" : "border-line text-ink hover:border-brand"
                    }`}
                  >
                    <Icon className="h-4 w-4" /> {label}
                  </button>
                ))}
              </div>
            </div>
            {price >= 1 && (
              <div className="space-y-1 rounded-xl bg-stone-50 p-3 text-xs">
                <div className="flex justify-between"><span className="text-body">Precio</span><span>{formatPrice(Math.round(price))}</span></div>
                {discount > 0 && (
                  <div className="flex justify-between"><span className="text-body">Descuento</span><span>− {formatPrice(discount)}</span></div>
                )}
                <div className="flex justify-between font-semibold text-ink"><span>Se suma a la caja ({METHOD_LABEL[method]})</span><span>{formatPrice(total)}</span></div>
              </div>
            )}
            {error && <p className="text-xs text-red-500">{error}</p>}
            <button
              onClick={() => save.mutate()}
              disabled={!name.trim() || !(price >= 1) || discInvalid || save.isPending}
              className="btn-brand w-full py-2.5 text-sm disabled:opacity-50"
            >
              {save.isPending ? <Loader2 className="inline h-4 w-4 animate-spin" /> : `Agregar a la venta · ${formatPrice(total)}`}
            </button>
          </div>
        )}
      </div>
    </div>
  );
}
