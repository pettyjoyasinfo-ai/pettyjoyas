<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Support\RevalidateFrontend;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    /** Configuración pública del sitio (barra superior, beneficios, etc.). */
    public function index()
    {
        return response()->json(SiteSetting::allWithDefaults());
    }

    /**
     * Upsert de una o varias claves de configuración.
     * Body: { "announcement": {...}, "features": {...} }
     */
    public function update(Request $request)
    {
        $data = $request->validate([
            'announcement'         => ['sometimes', 'array'],
            'announcement.enabled' => ['sometimes', 'boolean'],
            'announcement.items'   => ['sometimes', 'array'],
            'announcement.items.*.icon' => ['nullable', 'string', 'max:40'],
            'announcement.items.*.text' => ['required', 'string', 'max:160'],

            'features'               => ['sometimes', 'array'],
            'features.items'         => ['sometimes', 'array'],
            'features.items.*.icon'  => ['nullable', 'string', 'max:40'],
            'features.items.*.title' => ['required', 'string', 'max:80'],
            'features.items.*.text'  => ['nullable', 'string', 'max:120'],

            'hero'                  => ['sometimes', 'array'],
            'hero.slides'           => ['sometimes', 'array'],
            'hero.aspect'           => ['nullable', 'string', 'in:16/9,4/3,1/1'],
            'hero.slides.*.id'      => ['nullable', 'string', 'max:40'],
            'hero.slides.*.eyebrow' => ['nullable', 'string', 'max:80'],
            // Textos opcionales sobre cada imagen (el título también es el texto alternativo).
            'hero.slides.*.title'   => ['nullable', 'string', 'max:120'],
            'hero.slides.*.image'   => ['required', 'string', 'max:500'],
            'hero.slides.*.href'    => ['nullable', 'string', 'max:200'],
            'hero.slides.*.cta'     => ['nullable', 'string', 'max:30'],
            'hero.slides.*.enabled' => ['nullable', 'boolean'],

            'payment'                             => ['sometimes', 'array'],
            'payment.mercadopago_enabled'         => ['sometimes', 'boolean'],
            'payment.transferencia_enabled'       => ['sometimes', 'boolean'],
            'payment.descuento_transferencia'     => ['sometimes', 'integer', 'min:0', 'max:100'],
            'payment.transfer_bank'               => ['sometimes', 'nullable', 'string', 'max:80'],
            'payment.transfer_holder'             => ['sometimes', 'nullable', 'string', 'max:120'],
            'payment.transfer_alias'              => ['sometimes', 'nullable', 'string', 'max:80'],
            'payment.transfer_cbu'                => ['sometimes', 'nullable', 'string', 'max:40'],

            'shipping'                      => ['sometimes', 'array'],
            'shipping.domicilio_enabled'    => ['sometimes', 'boolean'],
            'shipping.retiro_enabled'       => ['sometimes', 'boolean'],
            'shipping.costo_estandar'       => ['sometimes', 'integer', 'min:0'],
            'shipping.gratis_desde'         => ['sometimes', 'integer', 'min:0'],
            'shipping.retiro_direccion'     => ['sometimes', 'nullable', 'string', 'max:200'],

            'promo'                  => ['sometimes', 'array'],
            'promo.enabled'          => ['sometimes', 'boolean'],
            'promo.items'            => ['sometimes', 'array', 'max:6'],
            'promo.items.*.id'       => ['nullable', 'string', 'max:40'],
            'promo.items.*.enabled'  => ['nullable', 'boolean'],
            'promo.items.*.title'    => ['required', 'string', 'max:90'],
            'promo.items.*.text'     => ['nullable', 'string', 'max:160'],
            'promo.items.*.bg'       => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'promo.items.*.fg'       => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'promo.items.*.image'    => ['nullable', 'string', 'max:500'],
            'promo.items.*.href'     => ['nullable', 'string', 'max:300'],
            'promo.items.*.cta'      => ['nullable', 'string', 'max:30'],
            'promo.items.*.days'     => ['nullable', 'array'],
            'promo.items.*.days.*'   => ['integer', 'between:0,6'],
            'promo.items.*.from'     => ['nullable', 'date_format:Y-m-d'],
            'promo.items.*.to'       => ['nullable', 'date_format:Y-m-d'],

            'badges'            => ['sometimes', 'array'],
            'badges.nuevo'      => ['sometimes', 'boolean'],
            'badges.oferta'     => ['sometimes', 'boolean'],
            'badges.destacado'  => ['sometimes', 'boolean'],
            'badges.agotado'    => ['sometimes', 'boolean'],

            'banners'                  => ['sometimes', 'array'],
            'banners.items'            => ['sometimes', 'array'],
            'banners.items.*.id'       => ['nullable', 'string', 'max:40'],
            'banners.items.*.eyebrow'  => ['nullable', 'string', 'max:80'],
            'banners.items.*.title'    => ['required', 'string', 'max:120'],
            'banners.items.*.image'    => ['nullable', 'string', 'max:500'],
            'banners.items.*.href'     => ['nullable', 'string', 'max:200'],
            'banners.items.*.cta'      => ['nullable', 'boolean'],
            'banners.items.*.slot'     => ['nullable', 'string', 'in:principal,chico-1,chico-2,alto'],

            'nosotros'                   => ['sometimes', 'array'],
            'nosotros.eyebrow'           => ['nullable', 'string', 'max:80'],
            'nosotros.title'             => ['nullable', 'string', 'max:120'],
            'nosotros.paragraphs'        => ['nullable', 'array'],
            'nosotros.paragraphs.*'      => ['nullable', 'string', 'max:600'],
            'nosotros.image'             => ['nullable', 'string', 'max:500'],

            'about'                   => ['sometimes', 'array'],
            'about.eyebrow'           => ['nullable', 'string', 'max:80'],
            'about.title'             => ['nullable', 'string', 'max:120'],
            'about.paragraphs'        => ['nullable', 'array'],
            'about.paragraphs.*'      => ['nullable', 'string', 'max:600'],
            'about.image1'            => ['nullable', 'string', 'max:500'],
            'about.image2'            => ['nullable', 'string', 'max:500'],
            'about.ctaText'           => ['nullable', 'string', 'max:80'],
            'about.ctaHref'           => ['nullable', 'string', 'max:200'],

            'collection'              => ['sometimes', 'array'],
            'collection.sideText'     => ['nullable', 'string', 'max:100'],
            'collection.eyebrow'      => ['nullable', 'string', 'max:80'],
            'collection.title'        => ['nullable', 'string', 'max:120'],
            'collection.image'        => ['nullable', 'string', 'max:500'],
            'collection.smallImage'   => ['nullable', 'string', 'max:500'],
            'collection.ctaText'      => ['nullable', 'string', 'max:80'],
            'collection.ctaHref'      => ['nullable', 'string', 'max:200'],

            'brands'              => ['sometimes', 'array'],
            'brands.heading'      => ['nullable', 'string', 'max:120'],
            'brands.items'        => ['sometimes', 'array'],
            'brands.items.*.id'   => ['nullable', 'string', 'max:40'],
            'brands.items.*.name' => ['required', 'string', 'max:80'],

            'navidad'                 => ['sometimes', 'array'],
            'navidad.theme_enabled'   => ['sometimes', 'boolean'],
            'navidad.game_enabled'    => ['sometimes', 'boolean'],
            'navidad.attempts'        => ['sometimes', 'integer', 'min:1', 'max:10'],
            'navidad.discount_type'   => ['sometimes', 'string', 'in:percent,fixed'],
            'navidad.discount_value'  => ['sometimes', 'integer', 'min:1', 'max:10000000'],
            'navidad.min_subtotal'    => ['sometimes', 'nullable', 'integer', 'min:0'],
            'navidad.valid_days'      => ['sometimes', 'integer', 'min:1', 'max:90'],
            'navidad.delay_seconds'   => ['sometimes', 'integer', 'min:0', 'max:120'],
            'navidad.title'           => ['sometimes', 'nullable', 'string', 'max:60'],

            'instagram'         => ['sometimes', 'array'],
            'instagram.urls'    => ['sometimes', 'array', 'max:6'],
            'instagram.urls.*'  => ['nullable', 'string', 'max:500', 'regex:/^https:\/\/(www\.)?instagram\.com\/(p|reel)\/[^\s]+$/i'],
        ]);

        if (isset($data['navidad'])) {
            if (($data['navidad']['discount_type'] ?? null) === 'percent' && ($data['navidad']['discount_value'] ?? 0) > 100) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'navidad.discount_value' => 'Un descuento en porcentaje no puede pasar de 100.',
                ]);
            }
            // Se guarda completo (sobre lo que ya había) para no perder claves al guardar una sola.
            $data['navidad'] = array_merge(SiteSetting::allWithDefaults()['navidad'], $data['navidad']);
        }

        foreach ($data as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        // El home (hero, banners, etc.) usa ISR — sin esto, los cambios acá no
        // se verían hasta que venza el caché. La etiqueta "settings" invalida
        // la copia de /settings que usan el anuncio, los beneficios y el home.
        RevalidateFrontend::paths(['/'], ['settings']);

        return response()->json(SiteSetting::allWithDefaults());
    }
}
