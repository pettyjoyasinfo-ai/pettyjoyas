"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { usePathname, useRouter } from "next/navigation";
import { Check, Copy, Gift, X } from "lucide-react";
import { API_URL } from "@/lib/api/client";
import type { NavidadSettings } from "@/lib/data/settings";

/**
 * Juego navideño: Papá Noel pasa en su trineo y hay que soltar el regalo para que
 * caiga en la chimenea. Embocar uno = cupón único (lo genera el backend, un solo uso).
 *
 * Es libre (sin email ni cuenta): el navegador guarda un id al azar y el servidor
 * cuenta los intentos por ese id (ver PlayNavidadGameAction). Se abre solo una vez,
 * a los `delay_seconds`; después queda el botón del regalo abajo a la izquierda.
 */

type Coupon = { code: string; label: string; minSubtotal: number | null; validUntil: string | null; used: boolean };
type GameState = {
  enabled: boolean;
  attempts: number;
  attemptsLeft: number;
  won: boolean;
  prize: string;
  coupon: Coupon | null;
};
type Phase = "loading" | "intro" | "playing" | "won" | "lost" | "error";

const DEVICE_KEY = "petty-navidad-device";
const year = () => new Date().getFullYear();
const cacheKey = () => `petty-navidad-${year()}`;
const autoKey = () => `petty-navidad-auto-${year()}`;
/** Páginas donde el juego no se abre solo (se está comprando). */
const NO_AUTO = ["/checkout", "/carrito", "/pago"];

function deviceId(): string {
  let id = localStorage.getItem(DEVICE_KEY);
  if (!id) {
    id = typeof crypto !== "undefined" && "randomUUID" in crypto
      ? crypto.randomUUID()
      : `${Date.now().toString(36)}-${Math.random().toString(36).slice(2)}-${Math.random().toString(36).slice(2)}`;
    localStorage.setItem(DEVICE_KEY, id);
  }
  return id;
}

function readCache(): { attemptsLeft: number; won: boolean } | null {
  try {
    return JSON.parse(localStorage.getItem(cacheKey()) ?? "null");
  } catch {
    return null;
  }
}
function writeCache(s: GameState) {
  localStorage.setItem(cacheKey(), JSON.stringify({ attemptsLeft: s.attemptsLeft, won: s.won }));
}

const money = (n: number) => `$${n.toLocaleString("es-AR")}`;

export function NavidadGame({ config }: { config: NavidadSettings }) {
  const pathname = usePathname();
  const [open, setOpen] = useState(false);
  // El botón se muestra recién después de leer el navegador (evita parpadeos).
  const [showButton, setShowButton] = useState(false);

  useEffect(() => {
    const cache = readCache();
    setShowButton(!(cache && !cache.won && cache.attemptsLeft <= 0));
  }, [open]);

  useEffect(() => {
    if (localStorage.getItem(autoKey())) return;
    if (NO_AUTO.some((p) => pathname?.startsWith(p))) return;
    const t = window.setTimeout(() => {
      localStorage.setItem(autoKey(), "1");
      setOpen(true);
    }, Math.max(0, config.delay_seconds) * 1000);
    return () => window.clearTimeout(t);
  }, [pathname, config.delay_seconds]);

  return (
    <>
      {showButton && !open && (
        <button
          type="button"
          onClick={() => setOpen(true)}
          aria-label="Abrir el juego de Navidad"
          title="Jugá y ganá un descuento"
          className="navidad-game-btn fixed bottom-[5.25rem] left-4 z-30 grid h-12 w-12 place-items-center rounded-full bg-brand text-white shadow-xl ring-2 ring-white transition hover:scale-105"
        >
          <Gift className="h-6 w-6" />
        </button>
      )}
      {open && <GameModal config={config} onClose={() => setOpen(false)} />}
    </>
  );
}

function GameModal({ config, onClose }: { config: NavidadSettings; onClose: () => void }) {
  const router = useRouter();
  const [phase, setPhase] = useState<Phase>("loading");
  const [state, setState] = useState<GameState | null>(null);
  const [error, setError] = useState("");
  const idRef = useRef("");

  const apply = useCallback((s: GameState) => {
    setState(s);
    writeCache(s);
  }, []);

  // Estado inicial desde el servidor.
  useEffect(() => {
    idRef.current = deviceId();
    if (!API_URL) {
      setError("El juego no está disponible en este momento.");
      setPhase("error");
      return;
    }
    fetch(`${API_URL}/navidad/juego?device_id=${encodeURIComponent(idRef.current)}`, { headers: { Accept: "application/json" } })
      .then((r) => (r.ok ? r.json() : Promise.reject(r)))
      .then((s: GameState) => {
        apply(s);
        setPhase(s.won ? "won" : !s.enabled ? "error" : s.attemptsLeft > 0 ? "intro" : "lost");
        if (!s.enabled && !s.won) setError("El juego navideño ya terminó. ¡Gracias por jugar!");
      })
      .catch(() => {
        setError("No pudimos cargar el juego. Probá de nuevo en un rato.");
        setPhase("error");
      });
  }, [apply]);

  // Escape cierra y la página de atrás no se mueve.
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && onClose();
    window.addEventListener("keydown", onKey);
    const prev = document.documentElement.style.overflow;
    document.documentElement.style.overflow = "hidden";
    return () => {
      window.removeEventListener("keydown", onKey);
      document.documentElement.style.overflow = prev;
    };
  }, [onClose]);

  /** Registra un tiro en el servidor. Devuelve true si se sigue jugando. */
  const onShot = useCallback(
    async (hit: boolean): Promise<boolean> => {
      try {
        const r = await fetch(`${API_URL}/navidad/juego/tiro`, {
          method: "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json" },
          body: JSON.stringify({ device_id: idRef.current, hit }),
        });
        const body = await r.json().catch(() => null);
        if (!r.ok) {
          if (body?.state) apply(body.state);
          setError(body?.message ?? "No pudimos registrar el tiro. Probá de nuevo.");
          setPhase(body?.state?.won ? "won" : body?.state && body.state.attemptsLeft <= 0 ? "lost" : "error");
          return false;
        }
        const s = body as GameState;
        apply(s);
        if (s.won) {
          window.setTimeout(() => setPhase("won"), 1400);
          return false;
        }
        if (s.attemptsLeft <= 0) {
          window.setTimeout(() => setPhase("lost"), 1100);
          return false;
        }
        return true;
      } catch {
        setError("Se cortó la conexión. Probá de nuevo.");
        setPhase("error");
        return false;
      }
    },
    [apply],
  );

  const title = config.title?.trim() || "¡Ayudá a Papá Noel!";

  return (
    <div className="fixed inset-0 z-[60] flex items-center justify-center bg-black/60 p-3 backdrop-blur-[2px]" onClick={onClose}>
      <div
        role="dialog"
        aria-modal="true"
        aria-label="Juego de Navidad"
        onClick={(e) => e.stopPropagation()}
        className="relative max-h-[calc(100dvh-1.5rem)] w-full max-w-[420px] overflow-y-auto rounded-3xl bg-white shadow-2xl"
      >
        <button
          type="button"
          onClick={onClose}
          aria-label="Cerrar"
          className="absolute right-3 top-3 z-10 grid h-9 w-9 place-items-center rounded-full bg-white/90 text-ink shadow transition hover:bg-white"
        >
          <X className="h-4 w-4" />
        </button>

        {phase === "loading" && (
          <div className="grid h-72 place-items-center text-sm text-muted">Cargando el juego…</div>
        )}

        {phase === "intro" && state && (
          <div className="p-6 pt-8 text-center">
            <div className="mx-auto mb-4 grid h-16 w-16 place-items-center rounded-full bg-brand-50 text-3xl">🎅</div>
            <h2 className="font-serif text-2xl font-semibold text-ink">{title}</h2>
            <p className="mt-2 text-sm text-body">
              Papá Noel pasa en su trineo. Tocá la pantalla para soltar el regalo y{" "}
              <strong className="text-ink">embocalo en la chimenea</strong>.
            </p>
            <div className="mt-5 rounded-2xl border border-dashed border-brand-300 bg-brand-50 px-4 py-3">
              <p className="text-xs uppercase tracking-wide text-brand">Premio</p>
              <p className="text-xl font-semibold text-brand">{state.prize}</p>
              {config.min_subtotal ? (
                <p className="mt-0.5 text-xs text-body">En compras desde {money(config.min_subtotal)}</p>
              ) : null}
            </div>
            <p className="mt-4 text-sm text-body">
              Te {state.attemptsLeft === 1 ? "queda" : "quedan"}{" "}
              <strong className="text-ink">{state.attemptsLeft} {state.attemptsLeft === 1 ? "intento" : "intentos"}</strong>
            </p>
            <button type="button" onClick={() => setPhase("playing")} className="btn-brand mt-5 w-full py-3 text-sm">
              ¡Jugar!
            </button>
          </div>
        )}

        {phase === "playing" && state && (
          <ChimneyGame attemptsLeft={state.attemptsLeft} attempts={state.attempts} onShot={onShot} />
        )}

        {phase === "won" && state?.coupon && (
          <WonScreen
            coupon={state.coupon}
            onShop={() => {
              onClose();
              router.push("/tienda");
            }}
          />
        )}

        {phase === "lost" && (
          <div className="p-6 pt-8 text-center">
            <div className="mx-auto mb-4 grid h-16 w-16 place-items-center rounded-full bg-stone-bg text-3xl">🎁</div>
            <h2 className="font-serif text-2xl font-semibold text-ink">¡Uy, esta vez no entró!</h2>
            <p className="mt-2 text-sm text-body">
              Se terminaron tus intentos. Igual te esperamos en la tienda con regalos para todos.
            </p>
            <button
              type="button"
              onClick={() => {
                onClose();
                router.push("/tienda");
              }}
              className="btn-brand mt-6 w-full py-3 text-sm"
            >
              Ver la tienda
            </button>
          </div>
        )}

        {phase === "error" && (
          <div className="p-6 pt-10 text-center">
            <p className="text-sm text-body">{error || "No pudimos cargar el juego."}</p>
            <button type="button" onClick={onClose} className="btn-brand mt-6 w-full py-3 text-sm">
              Cerrar
            </button>
          </div>
        )}
      </div>
    </div>
  );
}

function WonScreen({ coupon, onShop }: { coupon: Coupon; onShop: () => void }) {
  const [copied, setCopied] = useState(false);
  const inputRef = useRef<HTMLInputElement>(null);

  async function copy() {
    try {
      await navigator.clipboard.writeText(coupon.code);
    } catch {
      // Navegadores sin portapapeles: se deja el código seleccionado para copiarlo a mano.
      inputRef.current?.select();
      document.execCommand?.("copy");
    }
    setCopied(true);
    window.setTimeout(() => setCopied(false), 2500);
  }

  return (
    <div className="p-6 pt-8 text-center">
      <div className="mx-auto mb-3 grid h-16 w-16 place-items-center rounded-full bg-brand-50 text-3xl">🎉</div>
      <h2 className="font-serif text-2xl font-semibold text-ink">¡Embocaste!</h2>
      <p className="mt-1 text-sm text-body">
        Ganaste <strong className="text-brand">{coupon.label}</strong>
        {coupon.minSubtotal ? <> en compras desde {money(coupon.minSubtotal)}</> : null}.
      </p>

      <p className="mt-5 text-xs font-medium uppercase tracking-wide text-muted">Tu código de descuento</p>
      <div className="mt-2 flex items-stretch gap-2">
        <input
          ref={inputRef}
          readOnly
          value={coupon.code}
          onFocus={(e) => e.currentTarget.select()}
          aria-label="Código de descuento"
          className="min-w-0 flex-1 rounded-xl border-2 border-dashed border-brand-300 bg-brand-50 px-3 py-3 text-center font-mono text-lg font-semibold tracking-wider text-brand outline-none"
        />
        <button
          type="button"
          onClick={copy}
          className="btn-brand flex shrink-0 items-center gap-1.5 px-4 text-sm"
        >
          {copied ? <Check className="h-4 w-4" /> : <Copy className="h-4 w-4" />}
          {copied ? "¡Copiado!" : "Copiar"}
        </button>
      </div>

      {coupon.used ? (
        <p className="mt-4 rounded-xl bg-stone-bg px-3 py-2.5 text-sm text-body">Este código ya se usó en una compra.</p>
      ) : (
        <ol className="mt-4 space-y-1.5 rounded-xl bg-stone-bg px-4 py-3 text-left text-sm text-body">
          <li>1. Copiá el código.</li>
          <li>
            2. En el <strong className="text-ink">carrito</strong>, pegalo donde dice{" "}
            <strong className="text-ink">“Código de cupón”</strong> y aplicalo.
          </li>
          <li>
            3. Vale para <strong className="text-ink">una sola compra</strong>
            {coupon.validUntil ? <> hasta el <strong className="text-ink">{coupon.validUntil}</strong></> : null}.
          </li>
        </ol>
      )}

      <button type="button" onClick={onShop} className="btn-brand mt-5 w-full py-3 text-sm">
        Ir a la tienda
      </button>
      <p className="mt-2 text-[11px] text-muted">Si cerrás esta ventana, tocá el regalo de abajo para ver tu código otra vez.</p>
    </div>
  );
}

/* ─────────────────────────── El juego (canvas) ─────────────────────────── */

const W = 360;
const H = 440;
const SLEIGH_Y = 82;
const GRAVITY = 820;
const ROOF_Y = 372; // techo de la casa
const CHIMNEY_TOP = 318; // borde de arriba de la chimenea
const MOUTH = 22; // mitad de la boca (por donde entra el regalo)
const RIM = 31; // mitad del borde nevado
const GIFT = 11; // mitad del regalo
const GIFT_COLORS = ["#2a9d5c", "#3b82f6", "#a3172b", "#7c3aed"];

type Gift = { x: number; y: number; vx: number; vy: number; rot: number; vr: number; state: "held" | "falling" | "in" | "out" };
type Spark = { x: number; y: number; vx: number; vy: number; life: number; color: string };

function ChimneyGame({
  attempts,
  attemptsLeft: initialLeft,
  onShot,
}: {
  attempts: number;
  attemptsLeft: number;
  onShot: (hit: boolean) => Promise<boolean>;
}) {
  const canvasRef = useRef<HTMLCanvasElement>(null);
  const [left, setLeft] = useState(initialLeft);
  const [message, setMessage] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  // Estado del juego en refs: lo lee el loop de animación sin re-renderizar.
  const g = useRef({
    sleighX: W / 2,
    dir: 1,
    speed: 150,
    chimneyX: W / 2,
    gift: { x: W / 2, y: SLEIGH_Y + 24, vx: 0, vy: 0, rot: 0, vr: 0, state: "held" } as Gift,
    giftColor: GIFT_COLORS[0],
    sparks: [] as Spark[],
    snow: Array.from({ length: 45 }, (_, i) => ({ x: (i * 53) % W, y: (i * 97) % H, r: 1 + (i % 3), v: 18 + (i % 5) * 8 })),
    stars: Array.from({ length: 28 }, (_, i) => ({ x: (i * 71 + 13) % W, y: (i * 29 + 7) % 230, r: (i % 3) * 0.5 + 0.6 })),
    t: 0,
    canDrop: true,
    resolved: null as ((hit: boolean) => void) | null,
  });

  const drop = useCallback(() => {
    const s = g.current;
    if (!s.canDrop || s.gift.state !== "held") return;
    s.canDrop = false;
    s.gift = { x: s.sleighX, y: SLEIGH_Y + 24, vx: s.dir * s.speed, vy: 0, rot: 0, vr: s.dir * 3, state: "falling" };
  }, []);

  // Cuando el regalo termina de caer: avisa al servidor y prepara el próximo tiro.
  useEffect(() => {
    g.current.resolved = (hit: boolean) => {
      setBusy(true);
      setMessage(hit ? "¡Adentro! 🎉" : "¡Casi! 😅");
      setLeft((l) => Math.max(0, l - 1));
      const minWait = new Promise((r) => window.setTimeout(r, 900));
      onShot(hit).then(async (keepPlaying) => {
        await minWait;
        if (!keepPlaying) return; // el modal cambia de pantalla
        const s = g.current;
        s.chimneyX = 70 + Math.random() * (W - 140);
        s.giftColor = GIFT_COLORS[Math.floor(Math.random() * GIFT_COLORS.length)];
        s.gift = { x: s.sleighX, y: SLEIGH_Y + 24, vx: 0, vy: 0, rot: 0, vr: 0, state: "held" };
        s.speed = Math.min(210, s.speed + 12);
        s.canDrop = true;
        setMessage(null);
        setBusy(false);
      });
    };
  }, [onShot]);

  // Primera chimenea en un lugar al azar.
  useEffect(() => {
    g.current.chimneyX = 80 + Math.random() * (W - 160);
  }, []);

  // Teclado: espacio o Enter sueltan el regalo.
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === " " || e.key === "Enter") {
        e.preventDefault();
        drop();
      }
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [drop]);

  // Loop de animación.
  useEffect(() => {
    const canvas = canvasRef.current;
    if (!canvas) return;
    const ctx = canvas.getContext("2d");
    if (!ctx) return;
    let raf = 0;
    let last = performance.now();

    const frame = (now: number) => {
      const dt = Math.min(0.033, (now - last) / 1000);
      last = now;
      const s = g.current;
      s.t += dt;

      // Tamaño real del canvas (nítido en pantallas retina).
      const dpr = window.devicePixelRatio || 1;
      const cssW = canvas.clientWidth || W;
      if (canvas.width !== Math.round(cssW * dpr)) {
        canvas.width = Math.round(cssW * dpr);
        canvas.height = Math.round(((cssW * H) / W) * dpr);
      }
      const k = (cssW / W) * dpr;
      ctx.setTransform(k, 0, 0, k, 0, 0);

      // Trineo: va y viene.
      s.sleighX += s.dir * s.speed * dt;
      if (s.sleighX > W - 70) { s.sleighX = W - 70; s.dir = -1; }
      if (s.sleighX < 70) { s.sleighX = 70; s.dir = 1; }

      // Regalo.
      const gift = s.gift;
      if (gift.state === "held") {
        gift.x = s.sleighX;
        gift.y = SLEIGH_Y + 24 + Math.sin(s.t * 6) * 1.5;
      } else if (gift.state === "falling") {
        const prevBottom = gift.y + GIFT;
        gift.vy += GRAVITY * dt;
        gift.x += gift.vx * dt;
        gift.y += gift.vy * dt;
        gift.rot += gift.vr * dt;
        const bottom = gift.y + GIFT;
        const dx = gift.x - s.chimneyX;
        if (prevBottom < CHIMNEY_TOP && bottom >= CHIMNEY_TOP && gift.vy > 0) {
          if (Math.abs(dx) <= MOUTH - 5) {
            gift.state = "in";
            gift.vx = 0;
            gift.x = s.chimneyX + dx * 0.5;
            for (let i = 0; i < 26; i++) {
              const a = Math.random() * Math.PI - Math.PI;
              const v = 80 + Math.random() * 160;
              s.sparks.push({ x: s.chimneyX, y: CHIMNEY_TOP - 4, vx: Math.cos(a) * v, vy: Math.sin(a) * v, life: 1, color: i % 2 ? "#f4c542" : "#ffffff" });
            }
            s.resolved?.(true);
          } else if (Math.abs(dx) <= RIM + GIFT) {
            // Pegó en el borde: rebota afuera.
            gift.vy = -240;
            gift.vx = (dx > 0 ? 1 : -1) * 130;
            gift.vr *= -2;
          }
        }
        if (gift.state === "falling" && bottom >= ROOF_Y) {
          gift.y = ROOF_Y - GIFT;
          gift.state = "out";
          s.resolved?.(false);
        }
        if (gift.state === "falling" && (gift.x < -40 || gift.x > W + 40)) {
          gift.state = "out";
          s.resolved?.(false);
        }
      } else if (gift.state === "in") {
        gift.y += 90 * dt; // se hunde en la chimenea
      }

      // Chispas.
      s.sparks = s.sparks.filter((p) => (p.life -= dt * 1.1) > 0);
      for (const p of s.sparks) {
        p.vy += 260 * dt;
        p.x += p.vx * dt;
        p.y += p.vy * dt;
      }

      // Nieve.
      for (const f of s.snow) {
        f.y += f.v * dt;
        f.x += Math.sin(s.t + f.y * 0.02) * 6 * dt;
        if (f.y > H) { f.y = -4; f.x = Math.random() * W; }
      }

      draw(ctx, s);
      raf = requestAnimationFrame(frame);
    };
    raf = requestAnimationFrame(frame);
    return () => cancelAnimationFrame(raf);
  }, []);

  return (
    <div className="select-none">
      <div className="flex items-center justify-between bg-[#0b1d3a] px-4 pb-2 pt-4 pr-14 text-white">
        <span className="text-xs uppercase tracking-wide text-white/70">Intentos</span>
        <span className="flex gap-1" aria-label={`Te quedan ${left} de ${attempts} intentos`}>
          {Array.from({ length: attempts }, (_, i) => (
            <span key={i} className={`text-lg transition ${i < left ? "" : "opacity-25 grayscale"}`}>🎁</span>
          ))}
        </span>
      </div>
      <div className="relative">
        <canvas
          ref={canvasRef}
          onPointerDown={(e) => {
            e.preventDefault();
            drop();
          }}
          className="block w-full cursor-pointer touch-none"
          style={{ aspectRatio: `${W} / ${H}` }}
          aria-label="Juego: tocá para soltar el regalo sobre la chimenea"
        />
        {message && (
          <div className="pointer-events-none absolute inset-x-0 top-[38%] text-center">
            <span className="rounded-full bg-white/95 px-5 py-2 text-lg font-semibold text-ink shadow-lg">{message}</span>
          </div>
        )}
      </div>
      <div className="p-4">
        <button type="button" onClick={drop} disabled={busy} className="btn-brand w-full py-3 text-sm disabled:opacity-60">
          {busy ? "…" : "Soltar regalo"}
        </button>
        <p className="mt-2 text-center text-[11px] text-muted">Tocá la pantalla, el botón o la barra espaciadora.</p>
      </div>
    </div>
  );
}

/* Dibujo de la escena (coordenadas lógicas W × H). */
function draw(ctx: CanvasRenderingContext2D, s: {
  sleighX: number; dir: number; chimneyX: number; gift: Gift; giftColor: string; sparks: Spark[];
  snow: { x: number; y: number; r: number }[]; stars: { x: number; y: number; r: number }[]; t: number;
}) {
  // Cielo de noche.
  const sky = ctx.createLinearGradient(0, 0, 0, H);
  sky.addColorStop(0, "#0b1d3a");
  sky.addColorStop(1, "#24426b");
  ctx.fillStyle = sky;
  ctx.fillRect(0, 0, W, H);

  // Estrellas y luna.
  for (const st of s.stars) {
    ctx.globalAlpha = 0.5 + 0.5 * Math.sin(s.t * 2 + st.x);
    ctx.fillStyle = "#fff";
    ctx.beginPath();
    ctx.arc(st.x, st.y, st.r, 0, Math.PI * 2);
    ctx.fill();
  }
  ctx.globalAlpha = 1;
  ctx.fillStyle = "#fdf6d8";
  ctx.beginPath();
  ctx.arc(W - 52, 46, 20, 0, Math.PI * 2);
  ctx.fill();
  ctx.fillStyle = "#0f2347";
  ctx.beginPath();
  ctx.arc(W - 44, 41, 17, 0, Math.PI * 2);
  ctx.fill();

  // Casas lejanas.
  ctx.fillStyle = "#15294a";
  for (let i = 0; i < 6; i++) {
    const x = i * 66 - 10;
    ctx.fillRect(x, 300 - (i % 3) * 18, 54, 140);
  }

  // Chimenea (detrás del techo).
  const cx = s.chimneyX;
  ctx.fillStyle = "#9b3b2c";
  ctx.fillRect(cx - 26, CHIMNEY_TOP, 52, ROOF_Y - CHIMNEY_TOP + 6);
  ctx.strokeStyle = "rgba(0,0,0,0.25)";
  ctx.lineWidth = 1;
  for (let y = CHIMNEY_TOP + 10; y < ROOF_Y; y += 10) {
    ctx.beginPath();
    ctx.moveTo(cx - 26, y);
    ctx.lineTo(cx + 26, y);
    ctx.stroke();
    const off = ((y - CHIMNEY_TOP) / 10) % 2 ? 0 : 13;
    for (let x = cx - 26 + off; x < cx + 26; x += 26) {
      ctx.beginPath();
      ctx.moveTo(x, y - 10);
      ctx.lineTo(x, y);
      ctx.stroke();
    }
  }
  // Borde nevado con la boca oscura arriba.
  ctx.fillStyle = "#f4f8fb";
  roundRect(ctx, cx - RIM, CHIMNEY_TOP - 9, RIM * 2, 11, 5);
  ctx.fillStyle = "#1a0f0c";
  ctx.beginPath();
  ctx.ellipse(cx, CHIMNEY_TOP - 5, MOUTH, 3.5, 0, 0, Math.PI * 2);
  ctx.fill();

  // Regalo entrando: se corta a la altura de la boca, así parece que se mete.
  if (s.gift.state === "in") drawGift(ctx, s.gift, s.giftColor, CHIMNEY_TOP - 5);

  // Techo con nieve.
  ctx.fillStyle = "#3b2220";
  ctx.fillRect(0, ROOF_Y, W, H - ROOF_Y);
  ctx.fillStyle = "#f4f8fb";
  ctx.beginPath();
  ctx.moveTo(0, ROOF_Y + 8);
  for (let x = 0; x <= W; x += 20) ctx.quadraticCurveTo(x + 10, ROOF_Y - 4, x + 20, ROOF_Y + 6);
  ctx.lineTo(W, ROOF_Y - 2);
  ctx.lineTo(0, ROOF_Y - 2);
  ctx.closePath();
  ctx.fill();
  ctx.fillRect(0, ROOF_Y - 2, W, 6);
  // Tejas.
  ctx.strokeStyle = "rgba(0,0,0,0.25)";
  for (let y = ROOF_Y + 18; y < H; y += 14) {
    ctx.beginPath();
    ctx.moveTo(0, y);
    ctx.lineTo(W, y);
    ctx.stroke();
  }

  // Regalo cayendo o en el techo.
  if (s.gift.state !== "in") drawGift(ctx, s.gift, s.giftColor);

  // Trineo con Papá Noel.
  drawSleigh(ctx, s.sleighX, SLEIGH_Y, s.dir, s.t);

  // Chispas.
  for (const p of s.sparks) {
    ctx.globalAlpha = Math.max(0, p.life);
    ctx.fillStyle = p.color;
    ctx.beginPath();
    ctx.arc(p.x, p.y, 2.4, 0, Math.PI * 2);
    ctx.fill();
  }
  ctx.globalAlpha = 1;

  // Nieve.
  ctx.fillStyle = "rgba(255,255,255,0.85)";
  for (const f of s.snow) {
    ctx.beginPath();
    ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
    ctx.fill();
  }
}

function roundRect(ctx: CanvasRenderingContext2D, x: number, y: number, w: number, h: number, r: number) {
  ctx.beginPath();
  ctx.moveTo(x + r, y);
  ctx.arcTo(x + w, y, x + w, y + h, r);
  ctx.arcTo(x + w, y + h, x, y + h, r);
  ctx.arcTo(x, y + h, x, y, r);
  ctx.arcTo(x, y, x + w, y, r);
  ctx.closePath();
  ctx.fill();
}

function drawGift(ctx: CanvasRenderingContext2D, gift: Gift, color: string, clipTop?: number) {
  ctx.save();
  if (clipTop !== undefined) {
    ctx.beginPath();
    ctx.rect(0, 0, W, clipTop);
    ctx.clip();
  }
  ctx.translate(gift.x, gift.y);
  ctx.rotate(gift.rot);
  ctx.fillStyle = color;
  ctx.fillRect(-GIFT, -GIFT, GIFT * 2, GIFT * 2);
  ctx.fillStyle = "#f4c542";
  ctx.fillRect(-2.5, -GIFT, 5, GIFT * 2);
  ctx.fillRect(-GIFT, -2.5, GIFT * 2, 5);
  ctx.beginPath();
  ctx.ellipse(-5, -GIFT - 3, 5, 3.5, -0.5, 0, Math.PI * 2);
  ctx.ellipse(5, -GIFT - 3, 5, 3.5, 0.5, 0, Math.PI * 2);
  ctx.fill();
  ctx.restore();
}

function drawSleigh(ctx: CanvasRenderingContext2D, x: number, y: number, dir: number, t: number) {
  ctx.save();
  ctx.translate(x, y + Math.sin(t * 3) * 2);
  ctx.scale(dir, 1);

  // Reno adelante.
  ctx.strokeStyle = "#e8d7b9";
  ctx.lineWidth = 1.2;
  ctx.beginPath();
  ctx.moveTo(22, 2);
  ctx.lineTo(48, -2);
  ctx.stroke();
  ctx.fillStyle = "#8b5a2b";
  ctx.beginPath();
  ctx.ellipse(56, 0, 14, 7, 0, 0, Math.PI * 2);
  ctx.fill();
  ctx.strokeStyle = "#8b5a2b";
  ctx.lineWidth = 2.5;
  const leg = Math.sin(t * 10) * 4;
  for (const [lx, d] of [[48, leg], [52, -leg], [60, leg], [64, -leg]] as const) {
    ctx.beginPath();
    ctx.moveTo(lx, 4);
    ctx.lineTo(lx + d, 14);
    ctx.stroke();
  }
  ctx.beginPath();
  ctx.moveTo(66, -3);
  ctx.lineTo(70, -12);
  ctx.stroke();
  ctx.fillStyle = "#8b5a2b";
  ctx.beginPath();
  ctx.arc(72, -14, 5, 0, Math.PI * 2);
  ctx.fill();
  ctx.strokeStyle = "#d9b783";
  ctx.lineWidth = 1.5;
  ctx.beginPath();
  ctx.moveTo(70, -18); ctx.lineTo(66, -26); ctx.moveTo(68, -22); ctx.lineTo(64, -23);
  ctx.moveTo(74, -18); ctx.lineTo(76, -27); ctx.moveTo(75, -22); ctx.lineTo(79, -24);
  ctx.stroke();
  ctx.fillStyle = "#ff3b3b";
  ctx.beginPath();
  ctx.arc(77, -13, 2.2, 0, Math.PI * 2);
  ctx.fill();

  // Bolsa de regalos.
  ctx.fillStyle = "#7a4b2a";
  ctx.beginPath();
  ctx.arc(-20, -12, 11, 0, Math.PI * 2);
  ctx.fill();

  // Papá Noel.
  ctx.fillStyle = "#c41e31";
  ctx.beginPath();
  ctx.arc(2, -12, 11, 0, Math.PI * 2);
  ctx.fill();
  ctx.fillStyle = "#f1c9a5";
  ctx.beginPath();
  ctx.arc(4, -27, 7, 0, Math.PI * 2);
  ctx.fill();
  ctx.fillStyle = "#ffffff";
  ctx.beginPath();
  ctx.arc(4, -24, 7, 0, Math.PI);
  ctx.fill();
  ctx.fillStyle = "#c41e31";
  ctx.beginPath();
  ctx.moveTo(-3, -31);
  ctx.lineTo(11, -31);
  ctx.lineTo(15, -43);
  ctx.closePath();
  ctx.fill();
  ctx.fillStyle = "#ffffff";
  ctx.fillRect(-4, -33, 16, 3.5);
  ctx.beginPath();
  ctx.arc(15, -43, 3, 0, Math.PI * 2);
  ctx.fill();

  // Trineo.
  ctx.fillStyle = "#a3172b";
  roundRect(ctx, -32, -6, 56, 18, 6);
  ctx.fillStyle = "#f4c542";
  ctx.fillRect(-30, -2, 52, 3);
  ctx.strokeStyle = "#f4c542";
  ctx.lineWidth = 2.5;
  ctx.beginPath();
  ctx.moveTo(-32, 18);
  ctx.lineTo(24, 18);
  ctx.arc(24, 12, 6, Math.PI / 2, -Math.PI / 2, true);
  ctx.moveTo(-18, 12); ctx.lineTo(-18, 18);
  ctx.moveTo(12, 12); ctx.lineTo(12, 18);
  ctx.stroke();

  ctx.restore();
}
