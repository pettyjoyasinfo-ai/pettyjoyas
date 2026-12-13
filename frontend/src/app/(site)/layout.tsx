import { SiteHeader } from "@/components/layout/site-header";
import { SiteFooter } from "@/components/layout/site-footer";
import { CartDrawer } from "@/components/cart/cart-drawer";
import { ChatWidget } from "@/components/chat-widget";
import { PromoFloating } from "@/components/shop/promo-strip";
import { Announcement } from "@/components/layout/announcement";
import { RouteProgress } from "@/components/ui/route-progress";
import { MetaPixel } from "@/components/analytics/meta-pixel";
import { NavidadLights, NavidadSnow } from "@/components/navidad/navidad-deco";
import { NavidadGame } from "@/components/navidad/navidad-game";
import { getCategories } from "@/lib/data/products";
import { getSettings } from "@/lib/data/settings";

/** Chrome de la tienda: anuncio, header, footer, carrito y chat. */
export default async function SiteLayout({ children }: { children: React.ReactNode }) {
  // Las mismas categorías que usa el footer (getCategories está cacheada por
  // render y en el Data Cache): el menú las recibe ya resueltas y el navegador
  // no tiene que pedirlas a la API. Si falla, el menú las pide como antes.
  const [categories, settings] = await Promise.all([
    getCategories().catch(() => undefined),
    getSettings(),
  ]);
  const { navidad } = settings;

  return (
    // Tema navideño (Apariencia → Navidad): pisa los colores solo dentro de la
    // tienda. "contents" para no cambiar el armado de la página.
    <div className={navidad.theme_enabled ? "tema-navidad contents" : "contents"}>
      <MetaPixel />
      <RouteProgress />
      {navidad.theme_enabled && <NavidadSnow />}
      <Announcement />
      <SiteHeader initialCategories={categories} />
      {navidad.theme_enabled && <NavidadLights />}
      <main className="flex-1">{children}</main>
      <SiteFooter />
      <CartDrawer />
      <PromoFloating />
      {navidad.game_enabled && <NavidadGame config={navidad} />}
      <ChatWidget />
    </div>
  );
}
