"use client";

import { useEffect, useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { Check, Gift, Snowflake, Ticket } from "lucide-react";
import { Card, FieldLabel, Toggle } from "@/components/admin/ui";
import { Spinner } from "@/components/ui/spinner";
import { useSettings, useUpdateSettings } from "@/lib/api/admin";
import { adminApiFetch } from "@/lib/api/client";
import { DEFAULT_SETTINGS, type NavidadSettings } from "@/lib/data/settings";

const inp = "rounded-xl border border-line px-3.5 py-2.5 text-sm outline-none focus:border-brand";

type Summary = {
  campaign: string;
  players: number;
  shots: number;
  winners: number;
  couponsUsed: number;
  coupons: { code: string; label: string; createdAt: string; validUntil: string | null; used: boolean }[];
};

function prizeText(n: NavidadSettings): string {
  const value = n.discount_type === "fixed"
    ? `$${Number(n.discount_value || 0).toLocaleString("es-AR")} OFF`
    : `${n.discount_value || 0}% OFF`;
  const min = n.min_subtotal ? ` en compras desde $${Number(n.min_subtotal).toLocaleString("es-AR")}` : "";
  return `${value}${min} · un solo uso · vale ${n.valid_days} ${n.valid_days === 1 ? "día" : "días"}`;
}

/** Apariencia → Navidad: tema navideño de la tienda y juego de Papá Noel con cupón único. */
export function AppearanceNavidad() {
  const { data, isLoading } = useSettings();
  const save = useUpdateSettings();
  const [n, setN] = useState<NavidadSettings>(DEFAULT_SETTINGS.navidad);
  const [saved, setSaved] = useState(false);
  const [error, setError] = useState("");

  const summary = useQuery({
    queryKey: ["admin", "navidad-juego"],
    queryFn: () => adminApiFetch<Summary>("/admin/navidad/juego"),
  });

  useEffect(() => {
    if (data) setN({ ...DEFAULT_SETTINGS.navidad, ...(data.navidad ?? {}) });
  }, [data]);

  function set<K extends keyof NavidadSettings>(key: K, value: NavidadSettings[K]) {
    setN((prev) => ({ ...prev, [key]: value }));
  }
  const num = (v: string) => (v === "" ? 0 : Math.max(0, Math.round(Number(v))));

  async function onSave() {
    setSaved(false);
    setError("");
    if (n.attempts < 1 || n.attempts > 10) return setError("Los intentos tienen que ser entre 1 y 10.");
    if (n.discount_value < 1) return setError("Poné el descuento que se gana.");
    if (n.discount_type === "percent" && n.discount_value > 100) return setError("Un porcentaje no puede pasar de 100.");
    if (n.valid_days < 1) return setError("El cupón tiene que valer al menos 1 día.");
    try {
      await save.mutateAsync({
        navidad: { ...n, min_subtotal: n.min_subtotal ? n.min_subtotal : null, title: n.title?.trim() || null },
      });
      setSaved(true);
      setTimeout(() => setSaved(false), 2500);
    } catch (e) {
      setError(e instanceof Error ? e.message : "No se pudo guardar.");
    }
  }

  if (isLoading) return <Spinner className="text-brand" />;

  const s = summary.data;

  return (
    <Card title="Navidad: tema y juego de Papá Noel">
      <div className="flex flex-col gap-3">
        {/* Interruptores */}
        <div className="flex items-center gap-4 rounded-2xl border border-line p-4">
          <Snowflake className="h-5 w-5 shrink-0 text-brand" />
          <div className="flex-1">
            <p className="text-sm font-medium text-ink">Tema navideño en la tienda</p>
            <p className="text-xs text-muted">Colores de Navidad, nieve en el inicio y guirnalda de luces. El panel no cambia.</p>
          </div>
          <button type="button" onClick={() => set("theme_enabled", !n.theme_enabled)} aria-label="Prender o apagar el tema navideño">
            <Toggle on={n.theme_enabled} />
          </button>
        </div>

        <div className="flex items-center gap-4 rounded-2xl border border-line p-4">
          <Gift className="h-5 w-5 shrink-0 text-brand" />
          <div className="flex-1">
            <p className="text-sm font-medium text-ink">Juego: Papá Noel tira regalos</p>
            <p className="text-xs text-muted">
              Se abre como ventana en la tienda. Si emboca un regalo en la chimenea, gana un cupón único que copia y pega en el carrito.
            </p>
          </div>
          <button type="button" onClick={() => set("game_enabled", !n.game_enabled)} aria-label="Prender o apagar el juego">
            <Toggle on={n.game_enabled} />
          </button>
        </div>

        {/* Configuración del juego */}
        <div className="grid grid-cols-1 gap-4 rounded-2xl border border-line p-4 sm:grid-cols-2 lg:grid-cols-3">
          <label className="flex flex-col gap-1.5">
            <FieldLabel label="Intentos por persona" required />
            <input type="number" min={1} max={10} value={n.attempts} onChange={(e) => set("attempts", num(e.target.value))} className={inp} />
            <span className="text-[11px] text-muted">Tiros por celular o computadora (1 a 10).</span>
          </label>

          <label className="flex flex-col gap-1.5">
            <FieldLabel label="Tipo de descuento" required />
            <select value={n.discount_type} onChange={(e) => set("discount_type", e.target.value as NavidadSettings["discount_type"])} className={inp}>
              <option value="percent">Porcentaje (%)</option>
              <option value="fixed">Monto fijo ($)</option>
            </select>
          </label>

          <label className="flex flex-col gap-1.5">
            <FieldLabel label={n.discount_type === "percent" ? "Descuento (%)" : "Descuento ($)"} required />
            <input type="number" min={1} max={n.discount_type === "percent" ? 100 : undefined} value={n.discount_value} onChange={(e) => set("discount_value", num(e.target.value))} className={inp} />
          </label>

          <label className="flex flex-col gap-1.5">
            <FieldLabel label="Compra mínima ($)" optional />
            <input type="number" min={0} placeholder="Sin mínimo" value={n.min_subtotal ?? ""} onChange={(e) => set("min_subtotal", e.target.value === "" ? null : num(e.target.value))} className={inp} />
          </label>

          <label className="flex flex-col gap-1.5">
            <FieldLabel label="Días que vale el cupón" required />
            <input type="number" min={1} max={90} value={n.valid_days} onChange={(e) => set("valid_days", num(e.target.value))} className={inp} />
          </label>

          <label className="flex flex-col gap-1.5">
            <FieldLabel label="Abrir el juego solo a los (segundos)" required />
            <input type="number" min={0} max={120} value={n.delay_seconds} onChange={(e) => set("delay_seconds", num(e.target.value))} className={inp} />
            <span className="text-[11px] text-muted">Se abre una sola vez; después queda el botón del regalo.</span>
          </label>

          <label className="flex flex-col gap-1.5 sm:col-span-2 lg:col-span-3">
            <FieldLabel label="Título del juego" optional />
            <input type="text" maxLength={60} placeholder="¡Ayudá a Papá Noel!" value={n.title ?? ""} onChange={(e) => set("title", e.target.value)} className={inp} />
          </label>

          <p className="flex items-center gap-2 rounded-xl bg-stone-bg px-3.5 py-2.5 text-xs text-body sm:col-span-2 lg:col-span-3">
            <Ticket className="h-4 w-4 shrink-0 text-brand" /> Premio: <strong className="text-ink">{prizeText(n)}</strong>
          </p>
        </div>
      </div>

      <div className="mt-5 flex flex-wrap items-center gap-3">
        <button onClick={onSave} disabled={save.isPending} className="btn-brand px-5 py-2.5 text-xs">
          {save.isPending ? <Spinner /> : "Guardar Navidad"}
        </button>
        {saved && (
          <span className="flex items-center gap-1.5 text-sm text-green-700">
            <Check className="h-4 w-4" /> Guardado
          </span>
        )}
        {error && <span className="text-sm text-red-600">{error}</span>}
      </div>

      {/* Resultados de la campaña */}
      <div className="mt-6 border-t border-line pt-5">
        <p className="mb-3 text-xs font-semibold uppercase tracking-wide text-muted">
          Resultados {s ? `(${s.campaign.replace("navidad-", "Navidad ")})` : ""}
        </p>
        {summary.isLoading ? (
          <Spinner className="text-brand" />
        ) : !s ? (
          <p className="text-sm text-muted">No se pudieron cargar los resultados.</p>
        ) : (
          <>
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
              {[
                ["Jugaron", s.players],
                ["Tiros", s.shots],
                ["Ganaron", s.winners],
                ["Cupones usados", s.couponsUsed],
              ].map(([label, value]) => (
                <div key={label as string} className="rounded-xl border border-line px-4 py-3">
                  <p className="text-[11px] uppercase tracking-wide text-muted">{label}</p>
                  <p className="text-xl font-semibold text-ink">{value}</p>
                </div>
              ))}
            </div>
            <p className="mt-3 text-xs text-muted">
              Los cupones del juego no aparecen en Cupones: cada uno vale una sola compra. Estos son los últimos entregados.
            </p>
            {s.coupons.length > 0 && (
              <div className="mt-3 max-h-72 overflow-auto rounded-xl border border-line">
                <table className="w-full text-left text-sm">
                  <thead className="sticky top-0 bg-stone-bg text-[11px] uppercase tracking-wide text-muted">
                    <tr>
                      <th className="px-3 py-2 font-medium">Código</th>
                      <th className="px-3 py-2 font-medium">Premio</th>
                      <th className="px-3 py-2 font-medium">Ganado</th>
                      <th className="px-3 py-2 font-medium">Vale hasta</th>
                      <th className="px-3 py-2 font-medium">Estado</th>
                    </tr>
                  </thead>
                  <tbody>
                    {s.coupons.map((c) => (
                      <tr key={c.code} className="border-t border-line">
                        <td className="px-3 py-2 font-mono text-xs text-ink">{c.code}</td>
                        <td className="px-3 py-2">{c.label}</td>
                        <td className="px-3 py-2 text-body">{c.createdAt}</td>
                        <td className="px-3 py-2 text-body">{c.validUntil ?? "—"}</td>
                        <td className="px-3 py-2">
                          {c.used ? (
                            <span className="rounded-full bg-green-100 px-2 py-0.5 text-[11px] font-medium text-green-700">Usado</span>
                          ) : (
                            <span className="rounded-full bg-stone-bg px-2 py-0.5 text-[11px] font-medium text-body">Sin usar</span>
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </>
        )}
      </div>
    </Card>
  );
}
