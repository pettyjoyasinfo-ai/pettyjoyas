import { cache } from "react";
import { apiFetch, isApiConfigured } from "@/lib/api/client";

/**
 * Configuración del sitio editable desde el admin.
 * Lee de la API de Laravel (/settings) y cae a los defaults si el backend está
 * apagado o falla. Seguro de importar en server y cliente.
 */

export type AnnouncementItem = { icon?: string; text: string };
export type FeatureItem = { icon?: string; title: string; text?: string };
export type HeroSlide = {
  id?: string;
  /** Texto chico (cursiva) arriba del título. Opcional. */
  eyebrow?: string;
  /** Título que se muestra sobre la imagen (y su texto alternativo). Opcional. */
  title: string;
  image: string;
  href?: string;
  /** Texto del botón; solo se muestra si la imagen tiene a dónde llevar. */
  cta?: string;
  enabled?: boolean;
};

/** Formato de las imágenes del hero: todas iguales para que se vean parejas, lado a lado en PC. */
export const HERO_ASPECTS = {
  "16/9": { label: "Horizontal ancho (16:9)", css: "16 / 9", size: "1600 × 900 px" },
  "4/3": { label: "Horizontal (4:3)", css: "4 / 3", size: "1600 × 1200 px" },
  "1/1": { label: "Cuadrada (1:1)", css: "1 / 1", size: "1200 × 1200 px" },
} as const;
export type HeroAspect = keyof typeof HERO_ASPECTS;

export type BadgeSettings = {
  nuevo: boolean;
  oferta: boolean;
  destacado: boolean;
  agotado: boolean;
};

export type BannerItem = {
  id: string;
  eyebrow: string;
  title: string;
  image: string;
  href: string;
  cta: boolean;
  slot: "principal" | "chico-1" | "chico-2" | "alto";
};

export type AboutSettings = {
  eyebrow: string;
  title: string;
  paragraphs: string[];
  image1: string;
  image2: string;
  ctaText: string;
  ctaHref: string;
};

export type CollectionSettings = {
  sideText: string;
  eyebrow: string;
  title: string;
  image: string;
  smallImage: string;
  ctaText: string;
  ctaHref: string;
};

export type BrandItem = { id: string; name: string };
export type BrandsSettings = { heading: string; items: BrandItem[] };

export type InstagramSettings = { urls: string[] };

/** Flyer promocional del listado. days: 0=domingo … 6=sábado (vacío = todos los días). */
export type PromoItem = {
  id: string;
  enabled: boolean;
  title: string;
  text?: string | null;
  bg?: string | null;
  fg?: string | null;
  image?: string | null;
  href?: string | null;
  /** Texto del botón (solo se muestra si hay href). */
  cta?: string | null;
  days?: number[];
  from?: string | null;
  to?: string | null;
};
export type PromoSettings = { enabled: boolean; items: PromoItem[] };

/** Navidad: tema de la tienda + juego "Papá Noel tira regalos" (cupón único al embocar). */
export type NavidadSettings = {
  theme_enabled: boolean;
  game_enabled: boolean;
  /** Tiros por dispositivo. */
  attempts: number;
  discount_type: "percent" | "fixed";
  /** Porcentaje o pesos enteros, según discount_type. */
  discount_value: number;
  /** Compra mínima en pesos para usar el cupón (null = sin mínimo). */
  min_subtotal: number | null;
  /** Días que vale el cupón ganado. */
  valid_days: number;
  /** Segundos antes de que el juego se abra solo (0 = enseguida). */
  delay_seconds: number;
  title?: string | null;
};

export type SiteSettings = {
  announcement: { enabled: boolean; items: AnnouncementItem[] };
  features: { items: FeatureItem[] };
  hero: { slides: HeroSlide[]; aspect?: HeroAspect };
  badges: BadgeSettings;
  banners: { items: BannerItem[] };
  about: AboutSettings;
  collection: CollectionSettings;
  brands: BrandsSettings;
  instagram: InstagramSettings;
  promo: PromoSettings;
  navidad: NavidadSettings;
};

export const DEFAULT_SETTINGS: SiteSettings = {
  announcement: {
    enabled: true,
    items: [
      { icon: "Truck", text: "Envíos a todo el país · coordinás el costo por WhatsApp" },
      { icon: "Sparkles", text: "3 cuotas sin interés · Más de 30 años de trayectoria" },
    ],
  },
  features: {
    items: [
      { icon: "Truck", title: "Envío a todo el país", text: "Costo a coordinar por WhatsApp" },
      { icon: "ShieldCheck", title: "Compra protegida", text: "Pago seguro con MercadoPago" },
      { icon: "RefreshCcw", title: "Cambios sin vueltas", text: "30 días para cambios" },
      { icon: "Gem", title: "Garantía de por vida", text: "En el armado de cada pieza" },
    ],
  },
  hero: {
    slides: [
      { id: "hero-1", eyebrow: "El original", title: "Brillá siempre",   image: "/assets/img/slider/4/slider-1.png", href: "/tienda",              enabled: true },
      { id: "hero-2", eyebrow: "El original", title: "Recién llegadas",  image: "/assets/img/slider/4/slider-2.png", href: "/tienda?orden=nuevos", enabled: true },
      { id: "hero-3", eyebrow: "El original", title: "Bañadas en oro",   image: "/assets/img/slider/4/slider-3.png", href: "/tienda?material=oro", enabled: true },
      { id: "hero-4", eyebrow: "El original", title: "Formas únicas",    image: "/assets/img/slider/4/slider-4.png", href: "/tienda?oferta=1",     enabled: true },
    ],
  },
  badges: {
    nuevo: true,
    oferta: true,
    destacado: true,
    agotado: true,
  },
  banners: {
    items: [
      { id: "ban-1", eyebrow: "Colección",     title: "Anillos Art Déco 2024",        image: "/assets/img/banner/4/banner-1.jpg", href: "/tienda?categoria=anillos",    cta: true,  slot: "principal" },
      { id: "ban-2", eyebrow: "Tendencia",      title: "Conjuntos coordinados",        image: "/assets/img/banner/4/banner-2.jpg", href: "/tienda?categoria=conjuntos", cta: false, slot: "chico-1" },
      { id: "ban-3", eyebrow: "Recién llegado", title: "Joyas en oro",                 image: "/assets/img/banner/4/banner-3.jpg", href: "/tienda?material=oro",        cta: false, slot: "chico-2" },
      { id: "ban-4", eyebrow: "Colección",      title: "Anillos de oro con diamantes", image: "/assets/img/banner/4/banner-4.jpg", href: "/tienda?categoria=anillos",    cta: true,  slot: "alto" },
    ],
  },
  about: {
    eyebrow: "Colección Unity",
    title: "Ediciones limitadas, hechas para durar",
    paragraphs: [
      "Seleccionamos cada pieza combinando materiales nobles y buena terminación. Joyas pensadas para acompañarte en los momentos que importan —y para regalar lo que no se olvida.",
      "Anillos, collares, aros, pulseras y conjuntos: todo el universo de la joyería, con la calidad y el detalle que nos define.",
    ],
    image1: "/assets/img/about/about-1.jpg",
    image2: "/assets/img/about/about-2.jpg",
    ctaText: "Contactanos",
    ctaHref: "/contacto",
  },
  collection: {
    sideText: "Con nuevo look y nueva colección",
    eyebrow: "Armá tu propio set",
    title: "Nuestras mejores joyas",
    image: "/assets/img/product/collection/4/collection-1.jpg",
    smallImage: "/assets/img/product/collection/4/collection-sm-1.jpg",
    ctaText: "Ver esta colección",
    ctaHref: "/tienda?categoria=conjuntos",
  },
  brands: {
    heading: "Trabajamos con las mejores marcas",
    items: [
      { id: "b-casio",   name: "CASIO" },
      { id: "b-rolex",   name: "ROLEX" },
      { id: "b-citizen", name: "CITIZEN" },
      { id: "b-seiko",   name: "SEIKO" },
      { id: "b-tissot",  name: "TISSOT" },
      { id: "b-swatch",  name: "SWATCH" },
      { id: "b-festina", name: "FESTINA" },
      { id: "b-pandora", name: "PANDORA" },
    ],
  },
  instagram: {
    urls: [],
  },
  promo: {
    enabled: false,
    items: [],
  },
  navidad: {
    theme_enabled: false,
    game_enabled: false,
    attempts: 3,
    discount_type: "percent",
    discount_value: 10,
    min_subtotal: null,
    valid_days: 7,
    delay_seconds: 6,
    title: "¡Ayudá a Papá Noel!",
  },
};

// Caché de datos de Next (1 h, etiqueta "settings" para invalidar desde Laravel
// al guardar) + `cache()` de React para pedirlo una sola vez por render: lo
// usan el anuncio, los beneficios y el home a la vez. Ver nota en
// lib/data/products.ts sobre por qué el TTL no puede bajar de 3600.
export const getSettings = cache(async (): Promise<SiteSettings> => {
  if (!isApiConfigured()) return DEFAULT_SETTINGS;
  try {
    const data = await apiFetch<Partial<SiteSettings>>("/settings", {
      next: { revalidate: 3600, tags: ["settings"] },
    });
    return {
      announcement: data.announcement ?? DEFAULT_SETTINGS.announcement,
      features:     data.features     ?? DEFAULT_SETTINGS.features,
      hero:         data.hero         ?? DEFAULT_SETTINGS.hero,
      badges:       data.badges       ?? DEFAULT_SETTINGS.badges,
      banners:      data.banners      ?? DEFAULT_SETTINGS.banners,
      about:        data.about        ?? DEFAULT_SETTINGS.about,
      collection:   data.collection   ?? DEFAULT_SETTINGS.collection,
      brands:       data.brands       ?? DEFAULT_SETTINGS.brands,
      instagram:    data.instagram    ?? DEFAULT_SETTINGS.instagram,
      promo:        data.promo        ?? DEFAULT_SETTINGS.promo,
      navidad:      { ...DEFAULT_SETTINGS.navidad, ...(data.navidad ?? {}) },
    };
  } catch {
    return DEFAULT_SETTINGS;
  }
});
