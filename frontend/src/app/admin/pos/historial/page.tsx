"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { ArrowLeft, Banknote, Eye, Search, TrendingUp, X } from "lucide-react";
import { useQuery } from "@tanstack/react-query";
import { Badge, Card, PageHeader } from "@/components/admin/ui";
import { adminApiFetch } from "@/lib/api/client";
import { PAYMENT_METHOD_LABEL } from "@/lib/status-styles";
import { formatPrice } from "@/lib/utils";

type RegisterSummary = {
  id: number;
  status: "open" | "closed";
  opened_at: string;
  closed_at: string | null;
  opening_amount: number;
  closing_amount: number | null;
  expected_cash: number | null;
  notes: string | null;
  opened_by: string;
  closed_by: string | null;
  summary: {
    efectivo: { count: number; total: number };
    transferencia: { count: number; total: number };
    tarjeta: { count: number; total: number };
    total: number;
    count: number;
  };
  movements?: { id: number; type: "gasto" | "retiro"; amount: number; reason: string; user: string | null; created_at: string }[];
  movements_total?: number;
};

type SaleDetail = {
  id: string;
  number: string;
  status: string;
  paymentMethod: string;
  /** venta | cambio | devolucion (asiento de caja de un cambio) | agregado (artículo sumado a otra venta). */
  kind?: string;
  parentNumber?: string | null;
  total: number;
  customer: { name: string } | null;
  items: { name: string; variantLabel: string | null; unitPrice: number; quantity: number }[];
  createdAt: string;
};

const AR_TZ = "America/Argentina/Buenos_Aires";

function fmt(iso: string) {
  return new Date(iso).toLocaleString("es-AR", {
    day: "2-digit", month: "2-digit", year: "numeric",
    hour: "2-digit", minute: "2-digit",
    timeZone: AR_TZ,
  });
}

function fmtTime(iso: string) {
  return new Date(iso).toLocaleTimeString("es-AR", {
    hour: "2-digit", minute: "2-digit",
    timeZone: AR_TZ,
  });
}

export default function PosHistorialPage() {
  const [detailId, setDetailId] = useState<number | null>(null);
  const [search, setSearch] = useState("");
  const [debouncedQ, setDebouncedQ] = useState("");

  useEffect(() => {
    const t = setTimeout(() => setDebouncedQ(search), 300);
    return () => clearTimeout(t);
  }, [search]);

  const trimmedQ = debouncedQ.trim();
  const isSearching = trimmedQ.length >= 2;

  const { data: matchingSales = [], isLoading: searchLoading } = useQuery<SaleDetail[]>({
    queryKey: ["pos", "cash-register", "search-sales", trimmedQ],
    queryFn: async () => {
      const res = await adminApiFetch<SaleDetail[] | { data?: SaleDetail[] }>(
        `/orders?canal=local&q=${encodeURIComponent(trimmedQ)}&per_page=50`,
      );
      return Array.isArray(res) ? res : (res?.data ?? []);
    },
    enabled: isSearching,
    staleTime: 20_000,
  });

  const { data: registers = [], isLoading } = useQuery<RegisterSummary[]>({
    queryKey: ["pos", "cash-register", "history"],
    queryFn: () => adminApiFetch("/pos/cash-register/history"),
    staleTime: 30_000,
  });

  return (
    <>
      <PageHeader
        title="Historial de cajas"
        description="Registro de sesiones de caja abiertas y cerradas."
        action={
          <Link
            href="/admin/pos"
            className="flex items-center gap-1.5 rounded-xl border border-line px-3 py-1.5 text-xs font-medium text-ink hover:border-brand hover:text-brand"
          >
            <ArrowLeft className="h-3.5 w-3.5" /> Volver al POS
          </Link>
        }
      />

      {/* Buscador global de productos vendidos en cajas */}
      <div className="mb-6">
        <div className="flex items-center gap-2 rounded-xl border border-line bg-white px-3.5 py-2.5 focus-within:border-brand">
          <Search className="h-4 w-4 shrink-0 text-muted" />
          <input
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Buscar producto vendido en cajas (nombre, variante o N° de venta)…"
            className="w-full bg-transparent text-sm text-ink outline-none placeholder:text-muted"
          />
          {search && (
            <button
              type="button"
              onClick={() => setSearch("")}
              aria-label="Limpiar búsqueda"
              className="text-muted hover:text-ink"
            >
              <X className="h-3.5 w-3.5" />
            </button>
          )}
        </div>

        {isSearching && (
          <div className="mt-3">
            {searchLoading ? (
              <div className="rounded-2xl border border-line bg-white py-8 text-center text-sm text-muted">
                Buscando ventas…
              </div>
            ) : matchingSales.length === 0 ? (
              <div className="rounded-2xl border border-dashed border-line bg-white py-8 text-center text-sm text-muted">
                No se encontraron ventas en cajas para &ldquo;{trimmedQ}&rdquo;.
              </div>
            ) : (
              <Card
                title={`${matchingSales.length} ${matchingSales.length === 1 ? "venta encontrada" : "ventas encontradas"} para “${trimmedQ}”`}
                padded={false}
              >
                <div className="max-h-96 divide-y divide-line overflow-y-auto">
                  {matchingSales.map((s) => (
                    <SaleDetailRow key={s.id} sale={s} highlight={trimmedQ} showDate />
                  ))}
                </div>
              </Card>
            )}
          </div>
        )}
      </div>

      <DaySummary />

      {isLoading ? (
        <div className="py-16 text-center text-sm text-muted">Cargando historial…</div>
      ) : registers.length === 0 ? (
        <div className="rounded-2xl border border-dashed border-line py-16 text-center text-sm text-muted">
          No hay cajas registradas todavía.
        </div>
      ) : (
        <div className="space-y-4">
          {registers.map(r => {
            const diff = r.closing_amount != null && r.expected_cash != null
              ? r.closing_amount - r.expected_cash
              : null;
            const sinCaja = r.notes?.includes("sin caja") ?? false;

            return (
              <Card key={r.id} padded={false}>
                <div className="px-5 py-4">
                  {/* Header row */}
                  <div className="flex items-center justify-between gap-3 flex-wrap">
                    <div className="flex items-center gap-3">
                      <div className="grid h-9 w-9 place-items-center rounded-xl bg-stone-100">
                        <Banknote className="h-4 w-4 text-muted" />
                      </div>
                      <div>
                        <p className="text-sm font-semibold text-ink">
                          {fmt(r.opened_at)}
                          {r.closed_at && <span className="text-muted font-normal"> → {fmt(r.closed_at)}</span>}
                        </p>
                        <p className="text-xs text-muted">Abierta por {r.opened_by}{r.closed_by ? ` · Cerrada por ${r.closed_by}` : ""}</p>
                      </div>
                    </div>
                    <div className="flex items-center gap-2">
                      {sinCaja && <Badge className="bg-stone-100 text-stone-500">Sin caja</Badge>}
                      <Badge className={r.status === "open" ? "bg-green-50 text-green-700" : "bg-stone-100 text-stone-500"}>
                        {r.status === "open" ? "Abierta" : "Cerrada"}
                      </Badge>
                      <span className="text-xs font-semibold text-ink">{formatPrice(r.summary.total)} total</span>
                      <button
                        onClick={() => setDetailId(r.id)}
                        className="flex items-center gap-1 rounded-lg border border-line px-2.5 py-1.5 text-xs font-medium text-ink transition hover:border-brand hover:text-brand"
                      >
                        <Eye className="h-3.5 w-3.5" /> Ver detalles
                      </button>
                    </div>
                  </div>

                  {/* Sales breakdown */}
                  <div className="mt-4 grid grid-cols-3 gap-3">
                    {(["efectivo", "transferencia", "tarjeta"] as const).map(key => {
                      const row = r.summary[key];
                      const colors = {
                        efectivo: "bg-green-50 text-green-700",
                        transferencia: "bg-blue-50 text-blue-700",
                        tarjeta: "bg-brand-50 text-brand",
                      };
                      const labels = { efectivo: "Efectivo", transferencia: "Transfer", tarjeta: "Tarjeta" };
                      return (
                        <div key={key} className={`rounded-xl px-3 py-2.5 ${colors[key]}`}>
                          <p className="text-[10px] font-medium opacity-80">{labels[key]}</p>
                          <p className="text-sm font-semibold">{formatPrice(row.total)}</p>
                          <p className="text-[10px] opacity-70">{row.count} {row.count === 1 ? "venta" : "ventas"}</p>
                        </div>
                      );
                    })}
                  </div>

                  {/* Cash reconciliation */}
                  {r.status === "closed" && !sinCaja && (
                    <div className="mt-3 flex flex-wrap items-center gap-4 rounded-xl bg-stone-50 px-4 py-3 text-xs">
                      <div>
                        <span className="text-muted">Apertura</span>
                        <span className="ml-1.5 font-medium text-ink">{formatPrice(r.opening_amount)}</span>
                      </div>
                      <div>
                        <span className="text-muted">Esperado en caja</span>
                        <span className="ml-1.5 font-medium text-ink">{r.expected_cash != null ? formatPrice(r.expected_cash) : "—"}</span>
                      </div>
                      <div>
                        <span className="text-muted">Contado</span>
                        <span className="ml-1.5 font-medium text-ink">{r.closing_amount != null ? formatPrice(r.closing_amount) : "Sin conteo"}</span>
                      </div>
                      {diff != null && (
                        <div className={diff < 0 ? "text-red-600" : diff > 0 ? "text-amber-700" : "text-green-700"}>
                          <TrendingUp className="inline h-3 w-3" />
                          <span className="ml-1 font-semibold">{diff >= 0 ? "+" : ""}{formatPrice(diff)}</span>
                          <span className="ml-1 text-current/70">diferencia</span>
                        </div>
                      )}
                    </div>
                  )}

                  {(r.movements?.length ?? 0) > 0 && (
                    <div className="mt-3 rounded-xl border border-red-100 bg-red-50/50 px-4 py-3 text-xs">
                      <p className="mb-1.5 flex justify-between font-medium text-ink">
                        <span>Gastos y retiros de efectivo</span>
                        <span className="text-red-600">− {formatPrice(r.movements_total ?? 0)}</span>
                      </p>
                      <ul className="space-y-1">
                        {r.movements!.map(m => (
                          <li key={m.id} className="flex justify-between gap-3 text-body">
                            <span className="min-w-0 truncate">
                              {fmtTime(m.created_at)} · {m.type === "gasto" ? "Gasto" : "Retiro"}: {m.reason}{m.user ? ` (${m.user})` : ""}
                            </span>
                            <span className="shrink-0 text-red-600">− {formatPrice(m.amount)}</span>
                          </li>
                        ))}
                      </ul>
                      <p className="mt-1.5 text-[11px] text-muted">Se restan del efectivo esperado; las ventas no cambian.</p>
                    </div>
                  )}

                  {r.notes && !sinCaja && (
                    <p className="mt-2 text-xs text-muted italic">Nota: {r.notes}</p>
                  )}
                </div>
              </Card>
            );
          })}
        </div>
      )}

      {detailId != null && (
        <SalesDetailModal
          title="Ventas de la sesión"
          url={`/pos/cash-register/${detailId}/sales`}
          onClose={() => setDetailId(null)}
        />
      )}
    </>
  );
}

/** Fila compartida entre el buscador global y el modal de detalle de caja/día. */
function SaleDetailRow({
  sale: s,
  highlight = "",
  showDate = false,
}: {
  sale: SaleDetail;
  highlight?: string;
  showDate?: boolean;
}) {
  const needle = highlight.trim().toLowerCase();

  return (
    <div className="px-5 py-4">
      <div className="flex items-center justify-between gap-3">
        <div>
          <p className="flex items-center gap-2 text-sm font-semibold text-ink">
            <Link href={`/admin/pedidos/${s.id}`} className="hover:text-brand hover:underline">
              {s.number}
            </Link>
            {s.kind === "agregado" ? (
              <Badge className="bg-brand-50 text-brand normal-case">Agregado a {s.parentNumber ?? "una venta"}</Badge>
            ) : s.kind && s.kind !== "venta" && (
              <Badge className="bg-blue-50 text-blue-700">{s.kind === "cambio" ? "Cambio" : "Devolución"}</Badge>
            )}
          </p>
          <p className="text-xs text-muted">
            {showDate ? fmt(s.createdAt) : fmtTime(s.createdAt)} · {s.customer?.name ?? "Sin cliente"} ·{" "}
            {PAYMENT_METHOD_LABEL[s.paymentMethod] ?? s.paymentMethod}
          </p>
        </div>
        <span className="shrink-0 text-sm font-semibold text-ink">{formatPrice(s.total)}</span>
      </div>
      <ul className="mt-2 space-y-1">
        {s.items.map((it, idx) => {
          const matches =
            needle.length > 0 &&
            (it.name.toLowerCase().includes(needle) ||
              (it.variantLabel?.toLowerCase().includes(needle) ?? false));
          return (
            <li
              key={idx}
              className={`flex items-center justify-between gap-3 text-xs ${
                matches ? "font-medium text-brand" : "text-body"
              }`}
            >
              <span className="truncate">
                {it.name}{it.variantLabel ? ` · ${it.variantLabel}` : ""} x{it.quantity}
              </span>
              <span className="shrink-0">{formatPrice(it.unitPrice * it.quantity)}</span>
            </li>
          );
        })}
      </ul>
    </div>
  );
}

/** Detalle de ventas (de una caja o de un día): lo que se vendió, a qué hora y con qué medio. */
function SalesDetailModal({ title, url, onClose }: { title: string; url: string; onClose: () => void }) {
  const [filter, setFilter] = useState("");
  const { data: sales = [], isLoading } = useQuery<SaleDetail[]>({
    queryKey: ["pos", "sales-detail", url],
    queryFn: () => adminApiFetch(url),
  });

  const needle = filter.trim().toLowerCase();
  const filteredSales = needle
    ? sales.filter(
        (s) =>
          s.number.toLowerCase().includes(needle) ||
          (s.customer?.name?.toLowerCase().includes(needle) ?? false) ||
          s.items.some(
            (it) =>
              it.name.toLowerCase().includes(needle) ||
              (it.variantLabel?.toLowerCase().includes(needle) ?? false),
          ),
      )
    : sales;

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-ink/40 px-4 backdrop-blur-sm">
      <div className="flex max-h-[85vh] w-full max-w-lg flex-col rounded-2xl border border-line bg-white shadow-xl">
        <div className="flex items-center justify-between border-b border-line px-5 py-4">
          <h3 className="text-base font-semibold text-ink">{title}</h3>
          <button onClick={onClose} className="text-muted hover:text-ink">
            <X className="h-5 w-5" />
          </button>
        </div>

        {!isLoading && sales.length > 0 && (
          <div className="border-b border-line px-5 py-2.5">
            <div className="flex items-center gap-2 rounded-xl border border-line bg-stone-bg/60 px-3 py-1.5 focus-within:border-brand focus-within:bg-white">
              <Search className="h-3.5 w-3.5 shrink-0 text-muted" />
              <input
                value={filter}
                onChange={(e) => setFilter(e.target.value)}
                placeholder="Filtrar por producto, cliente o N°…"
                className="w-full bg-transparent text-xs text-ink outline-none placeholder:text-muted"
              />
              {filter && (
                <button
                  type="button"
                  onClick={() => setFilter("")}
                  aria-label="Limpiar filtro"
                  className="text-muted hover:text-ink"
                >
                  <X className="h-3.5 w-3.5" />
                </button>
              )}
            </div>
          </div>
        )}

        <div className="overflow-y-auto">
          {isLoading ? (
            <div className="py-16 text-center text-sm text-muted">Cargando ventas…</div>
          ) : sales.length === 0 ? (
            <div className="py-16 text-center text-sm text-muted">No hubo ventas.</div>
          ) : filteredSales.length === 0 ? (
            <div className="py-16 text-center text-sm text-muted">
              No hay ventas que coincidan con &ldquo;{filter.trim()}&rdquo;.
            </div>
          ) : (
            <div className="divide-y divide-line">
              {filteredSales.map((s) => (
                <SaleDetailRow key={s.id} sale={s} highlight={filter} />
              ))}
            </div>
          )}
        </div>
      </div>
    </div>
  );
}

type DayRow = {
  date: string;
  count: number;
  total: number;
  registers: number;
  efectivo: { count: number; total: number };
  transferencia: { count: number; total: number };
  tarjeta: { count: number; total: number };
  movements?: { count: number; total: number };
};

/**
 * Total de cada día (hora argentina), sumado desde los pedidos del POS: junta todas las cajas
 * del día y no mezcla un día con otro aunque una caja haya quedado abierta de un día para el otro.
 */
function DaySummary() {
  const [openDay, setOpenDay] = useState<string | null>(null);
  const { data: rows = [] } = useQuery<DayRow[]>({
    queryKey: ["pos", "cash-register", "days"],
    queryFn: () => adminApiFetch("/pos/cash-register/days?dias=7"),
    staleTime: 30_000,
  });
  if (rows.length === 0) return null;

  const colors = {
    efectivo: "bg-green-50 text-green-700",
    transferencia: "bg-blue-50 text-blue-700",
    tarjeta: "bg-brand-50 text-brand",
  };
  const labels = { efectivo: "Efectivo", transferencia: "Transfer", tarjeta: "Tarjeta" };

  return (
    <section className="mb-6">
      <h2 className="mb-1 text-sm font-semibold text-ink">Resumen por día</h2>
      <p className="mb-3 text-xs text-muted">
        Suma todas las ventas del POS de cada día (hora argentina), aunque se hayan hecho en varias cajas.
      </p>
      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        {rows.map((d) => (
          <Card key={d.date}>
            <div className="flex items-baseline justify-between gap-2">
              <p className="text-sm font-semibold text-ink">
                {(() => {
                  const l = new Date(`${d.date}T12:00:00`).toLocaleDateString("es-AR", { weekday: "long", day: "2-digit", month: "long" });
                  return l.charAt(0).toUpperCase() + l.slice(1);
                })()}
              </p>
              <span className="text-[11px] text-muted">
                {d.registers > 0 ? `${d.registers} ${d.registers === 1 ? "caja abierta" : "cajas abiertas"}` : "caja del día anterior"}
              </span>
            </div>
            <p className="mt-1 text-lg font-semibold text-ink">{formatPrice(d.total)}</p>
            <p className="text-[11px] text-muted">{d.count} {d.count === 1 ? "venta" : "ventas"}</p>
            <div className="mt-3 grid grid-cols-3 gap-2">
              {(["efectivo", "transferencia", "tarjeta"] as const).map((m) => (
                <div key={m} className={`rounded-lg px-2 py-1.5 ${colors[m]}`}>
                  <p className="text-[10px] font-medium opacity-80">{labels[m]}</p>
                  <p className="text-xs font-semibold">{formatPrice(d[m].total)}</p>
                  <p className="text-[10px] opacity-70">{d[m].count}</p>
                </div>
              ))}
            </div>
            {(d.movements?.total ?? 0) > 0 && (
              <p className="mt-2 text-[11px] text-body">
                Gastos y retiros: <span className="font-medium text-red-600">− {formatPrice(d.movements!.total)}</span>
                <span className="text-muted"> ({d.movements!.count})</span>
              </p>
            )}
            <button
              onClick={() => setOpenDay(d.date)}
              className="mt-3 flex w-full items-center justify-center gap-1.5 rounded-lg border border-line py-1.5 text-xs font-medium text-ink transition hover:border-brand hover:text-brand"
            >
              <Eye className="h-3.5 w-3.5" /> Ver ventas del día
            </button>
          </Card>
        ))}
      </div>
      {openDay && (
        <SalesDetailModal
          title={`Ventas del ${new Date(`${openDay}T12:00:00`).toLocaleDateString("es-AR", { weekday: "long", day: "2-digit", month: "long" })}`}
          url={`/pos/cash-register/days/${openDay}/sales`}
          onClose={() => setOpenDay(null)}
        />
      )}
    </section>
  );
}
