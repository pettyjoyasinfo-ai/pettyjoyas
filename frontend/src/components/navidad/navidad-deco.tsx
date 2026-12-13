/**
 * Decoración del tema navideño (se prende en Apariencia → Navidad).
 * Todo es CSS (ver "NAVIDAD" en globals.css): no carga imágenes ni scripts.
 * Las posiciones salen del índice (no de Math.random) para que el servidor y el
 * navegador dibujen lo mismo.
 */

const FLAKES = 26;
const BULBS = 36;
const BULB_COLORS = ["#e63946", "#f4c542", "#2a9d5c", "#3b82f6", "#f97316"];

/** Copos de nieve cayendo sobre la primera pantalla (no tapan clics). */
export function NavidadSnow() {
  return (
    <div aria-hidden className="navidad-snow">
      {Array.from({ length: FLAKES }, (_, i) => {
        const left = (i * 37 + 11) % 100;
        const size = 8 + ((i * 7) % 10);
        const duration = 9 + ((i * 13) % 9);
        const delay = -((i * 5.3) % duration);
        const drift = ((i % 5) - 2) * 18;
        return (
          <span
            key={i}
            style={{
              left: `${left}%`,
              fontSize: size,
              animationDuration: `${duration}s`,
              animationDelay: `${delay}s`,
              ["--drift" as string]: `${drift}px`,
            }}
          >
            ❄
          </span>
        );
      })}
    </div>
  );
}

/** Guirnalda de luces de colores debajo del header. */
export function NavidadLights() {
  return (
    <div aria-hidden className="navidad-lights">
      {Array.from({ length: BULBS }, (_, i) => (
        <span
          key={i}
          style={{
            background: BULB_COLORS[i % BULB_COLORS.length],
            color: BULB_COLORS[i % BULB_COLORS.length],
            animationDelay: `${(i % 4) * 0.45}s`,
          }}
        />
      ))}
    </div>
  );
}
