"use client";

import { useState } from "react";
import { Loader2, Trash2, Wallet, X } from "lucide-react";
import { useMutation, useQueryClient } from "@tanstack/react-query";
import { FieldLabel } from "@/components/admin/ui";
import { adminApiFetch } from "@/lib/api/client";
import { formatPrice } from "@/lib/utils";

export type CashMovement = {
  id: number;
  type: "gasto" | "retiro";
  amount: number;
  reason: string;
  user: string | null;
  created_at: string;
};

const TZ = "America/Argentina/Buenos_Aires";
const hora = (iso: string) => new Date(iso).toLocaleTimeString("es-AR", { hour: "2-digit", minute: "2-digit", timeZone: TZ });
export const movementLabel = (t: CashMovement["type"]) => (t === "gasto" ? "Gasto" : "Retiro");

/**
 * Ventana para registrar gastos y retiros de efectivo de la caja abierta (mejoras de caja,
 * parte 3). El importe se resta del efectivo de la caja; las ventas y los totales de
 * transferencia y tarjeta no cambian. También lista lo cargado hoy y deja borrar un error.
 */
export function CashMovementsModal({
  movements,
  cashExpected,
  onClose,
}: {
  movements: CashMovement[];
  cashExpected: number;
  onClose: () => void;
}) {
  const qc = useQueryClient();
  const [type, setType] = useState<CashMovement["type"]>("gasto");
  const [amount, setAmount] = useState(0);
  const [reason, setReason] = useState("");
  const [error, setError] = useState("");
  const [done, setDone] = useState("");

  // El servidor devuelve la caja ya actualizada: se usa al toque y después se refresca igual.
  const refresh = (register?: unknown) => {
    if (register) qc.setQueryData(["pos", "cash-register"], register);
    void qc.invalidateQueries({ queryKey: ["pos", "cash-register"] });
  };

  const save = useMutation({
    mutationFn: () =>
      adminApiFetch<{ register: unknown }>("/pos/cash-register/movements", {
        method: "POST",
        body: JSON.stringify({ type, amount: Math.round(amount), reason: reason.trim() }),
      }),
    onSuccess: res => {
      setDone(`${movementLabel(type)} de ${formatPrice(Math.round(amount))} registrado.`);
      setAmount(0); setReason(""); setError("");
      refresh(res.register);
    },
    onError: (e: Error) => setError(e.message || "No se pudo registrar. Probá de nuevo."),
  });

  const remove = useMutation({
    mutationFn: (id: number) => adminApiFetch<{ register: unknown }>(`/pos/cash-register/movements/${id}`, { method: "DELETE" }),
    onSuccess: res => { setDone(""); refresh(res.register); },
    onError: (e: Error) => setError(e.message || "No se pudo borrar."),
  });

  const total = movements.reduce((s, m) => s + m.amount, 0);

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
      <div className="max-h-[92vh] w-full max-w-md overflow-y-auto rounded-2xl bg-white p-6 shadow-xl">
        <div className="mb-4 flex items-center justify-between">
          <h3 className="font-display text-lg text-ink">Gastos y retiros de efectivo</h3>
          <button onClick={onClose} aria-label="Cerrar"><X className="h-4 w-4 text-muted" /></button>
        </div>

        <div className="mb-4 rounded-xl bg-stone-50 p-3 text-xs text-body">
          Efectivo en la caja según el sistema: <strong className="text-ink">{formatPrice(cashExpected)}</strong>
          <p className="mt-1 text-muted">Se resta del efectivo de la caja. Las ventas y los totales de transferencia y tarjeta no cambian.</p>
        </div>

        <div className="space-y-3">
          <div className="flex flex-col gap-1.5">
            <FieldLabel label="Tipo" required />
            <div className="grid grid-cols-2 gap-2">
              {([
                { key: "gasto", label: "Gasto", hint: "Compras, pagos del local" },
                { key: "retiro", label: "Retiro", hint: "Sacar plata de la caja" },
              ] as const).map(o => (
                <button
                  key={o.key}
                  type="button"
                  onClick={() => setType(o.key)}
                  className={`rounded-xl border px-3 py-2.5 text-left transition ${
                    type === o.key ? "border-brand bg-brand-50 text-brand" : "border-line text-ink hover:border-brand"
                  }`}
                >
                  <span className="block text-sm font-medium">{o.label}</span>
                  <span className="block text-[11px] text-muted">{o.hint}</span>
                </button>
              ))}
            </div>
          </div>
          <label className="flex flex-col gap-1.5">
            <FieldLabel label="Importe (pesos)" required />
            <div className="flex items-center gap-1.5 rounded-xl border border-line px-3.5 py-2.5 focus-within:border-brand">
              <span className="text-sm text-muted">$</span>
              <input
                type="number" min="1" step="1" inputMode="numeric"
                value={amount || ""}
                onChange={e => { setAmount(Number(e.target.value)); setError(""); setDone(""); }}
                className="flex-1 bg-transparent text-sm outline-none"
                autoFocus
              />
            </div>
          </label>
          <label className="flex flex-col gap-1.5">
            <FieldLabel label="Motivo" required />
            <input
              value={reason}
              onChange={e => { setReason(e.target.value); setError(""); setDone(""); }}
              maxLength={200}
              placeholder={type === "gasto" ? "Ej: bolsas y papel de regalo" : "Ej: retiro de David"}
              className="w-full rounded-xl border border-line px-3.5 py-2.5 text-sm outline-none focus:border-brand"
            />
          </label>
          {error && <p className="text-xs text-red-500">{error}</p>}
          {done && <p className="text-xs text-green-700">{done}</p>}
          <button
            onClick={() => save.mutate()}
            disabled={!(amount >= 1) || !reason.trim() || save.isPending}
            className="btn-brand w-full py-2.5 text-sm disabled:opacity-50"
          >
            {save.isPending
              ? <Loader2 className="inline h-4 w-4 animate-spin" />
              : amount >= 1 ? `Registrar ${type} de ${formatPrice(Math.round(amount))}` : `Registrar ${type}`}
          </button>
        </div>

        {movements.length > 0 && (
          <div className="mt-5 border-t border-line pt-4">
            <p className="mb-2 flex items-center justify-between text-xs font-medium text-ink">
              <span>Cargados en esta caja</span>
              <span>− {formatPrice(total)}</span>
            </p>
            <ul className="divide-y divide-line text-sm">
              {movements.map(m => (
                <li key={m.id} className="flex items-center gap-3 py-2">
                  <Wallet className="h-4 w-4 shrink-0 text-muted" />
                  <div className="min-w-0 flex-1">
                    <p className="truncate text-ink">{m.reason}</p>
                    <p className="text-[11px] text-muted">{movementLabel(m.type)} · {hora(m.created_at)}{m.user ? ` · ${m.user}` : ""}</p>
                  </div>
                  <span className="shrink-0 font-medium text-red-600">− {formatPrice(m.amount)}</span>
                  <button
                    onClick={() => { if (window.confirm(`¿Borrar "${m.reason}"? Vuelve a sumar ${formatPrice(m.amount)} al efectivo.`)) remove.mutate(m.id); }}
                    disabled={remove.isPending}
                    className="text-muted hover:text-red-500"
                    aria-label="Borrar"
                    title="Borrar (si se cargó por error)"
                  >
                    <Trash2 className="h-3.5 w-3.5" />
                  </button>
                </li>
              ))}
            </ul>
          </div>
        )}
      </div>
    </div>
  );
}
