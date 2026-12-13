<?php

namespace App\Actions\Marketing;

use App\Enums\CouponType;
use App\Models\Coupon;
use App\Models\NavidadGamePlay;
use App\Models\SiteSetting;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Juego navideño: Papá Noel tira regalos y hay que embocar uno en la chimenea.
 *
 * El juego es libre (sin email ni cuenta): cada navegador tiene un id al azar y los
 * intentos se cuentan por ese id en el servidor. El primer regalo embocado gana un
 * cupón ÚNICO de un solo uso con el descuento configurado en Apariencia → Navidad;
 * si vuelve a abrir el juego, ve el mismo código.
 *
 * Como el juego corre en el navegador, alguien que sepa podría saltear el juego o
 * borrar sus datos y volver a jugar. Para que no se puedan sacar cupones en serie
 * hay un tope de premios por conexión (IP) por día, además del límite de pedidos.
 */
class PlayNavidadGameAction
{
    /** Premios por día desde una misma conexión (una casa o un celular comparten IP). */
    public const MAX_WINS_PER_IP_PER_DAY = 10;

    /** Campaña actual: los intentos vuelven a cero cada Navidad. */
    public static function campaign(): string
    {
        return 'navidad-'.CarbonImmutable::now(BusinessTime::TZ)->year;
    }

    public static function config(): array
    {
        return SiteSetting::allWithDefaults()['navidad'];
    }

    /** Estado del juego para un dispositivo (intentos que le quedan y cupón si ganó). */
    public function status(string $deviceId): array
    {
        $play = NavidadGamePlay::with('coupon')
            ->where('campaign', static::campaign())
            ->where('device_id', $deviceId)
            ->first();

        return $this->present($play);
    }

    /**
     * Registra un tiro. $hit = el regalo entró en la chimenea (lo decide el juego).
     *
     * @throws RuntimeException si el juego está apagado o ya no le quedan intentos.
     */
    public function shot(string $deviceId, bool $hit, ?string $ip): array
    {
        $config = static::config();
        if (! $config['game_enabled']) {
            throw new RuntimeException('El juego navideño ya terminó. ¡Gracias por jugar!');
        }

        $play = DB::transaction(function () use ($deviceId, $hit, $ip, $config) {
            $play = $this->lockPlay($deviceId, $ip);

            if ($play->won) {
                return $play; // ya ganó: se le vuelve a mostrar su código
            }
            if ($play->attempts_used >= (int) $config['attempts']) {
                throw new RuntimeException('Ya usaste todos tus intentos.');
            }

            $play->attempts_used++;

            if ($hit) {
                if ($ip && $this->winsTodayFromIp($ip) >= static::MAX_WINS_PER_IP_PER_DAY) {
                    // La transacción se deshace: este tiro no le cuenta como intento.
                    throw new RuntimeException('Hoy ya se entregaron muchos premios desde esta conexión. Probá de nuevo mañana.');
                }

                $play->won = true;
                $play->coupon_id = $this->createCoupon($config)->id;
            }

            $play->ip = $ip ?: $play->ip;
            $play->save();

            return $play;
        });

        return $this->present($play->load('coupon'));
    }

    /** Fila del dispositivo bloqueada para esta transacción (se crea si es su primer tiro). */
    private function lockPlay(string $deviceId, ?string $ip): NavidadGamePlay
    {
        $campaign = static::campaign();

        try {
            NavidadGamePlay::firstOrCreate(
                ['campaign' => $campaign, 'device_id' => $deviceId],
                ['ip' => $ip],
            );
        } catch (QueryException) {
            // Dos tiros simultáneos crearon la misma fila: la otra ya existe, se sigue.
        }

        return NavidadGamePlay::where('campaign', $campaign)
            ->where('device_id', $deviceId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function winsTodayFromIp(string $ip): int
    {
        $today = CarbonImmutable::now(BusinessTime::TZ)->toDateString();

        return NavidadGamePlay::where('campaign', static::campaign())
            ->where('ip', $ip)
            ->where('won', true)
            ->where('updated_at', '>=', BusinessTime::startOfDay($today)->utc())
            ->count();
    }

    private function createCoupon(array $config): Coupon
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // sin 0/O ni 1/I: se copian a mano también
        do {
            $code = 'NAVIDAD-';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (Coupon::where('code', $code)->exists());

        // expires_at es una fecha y el cupón deja de valer al empezar ese día:
        // se guarda el día siguiente al último día válido.
        $lastDay = CarbonImmutable::now(BusinessTime::TZ)->addDays((int) $config['valid_days']);

        return Coupon::create([
            'code'         => $code,
            'type'         => $config['discount_type'] === 'fixed' ? CouponType::Fixed : CouponType::Percent,
            'value'        => (int) $config['discount_value'],
            'min_subtotal' => $config['min_subtotal'] ? (int) $config['min_subtotal'] : null,
            'max_uses'     => 1,
            'used_count'   => 0,
            'expires_at'   => $lastDay->addDay()->toDateString(),
            'active'       => true,
            'is_public'    => false,
            'description'  => 'Premio del juego navideño',
            'source'       => Coupon::SOURCE_NAVIDAD,
        ]);
    }

    public static function discountLabel(string $type, int $value): string
    {
        return $type === 'fixed'
            ? '$'.number_format($value, 0, ',', '.').' OFF'
            : $value.'% OFF';
    }

    private function present(?NavidadGamePlay $play): array
    {
        $config = static::config();
        $attempts = (int) $config['attempts'];
        $coupon = $play?->won ? $play->coupon : null;

        return [
            'enabled'      => (bool) $config['game_enabled'],
            'attempts'     => $attempts,
            'attemptsLeft' => $play?->won ? 0 : max(0, $attempts - (int) ($play?->attempts_used ?? 0)),
            'won'          => (bool) $play?->won,
            'prize'        => static::discountLabel($config['discount_type'], (int) $config['discount_value']),
            'coupon'       => $coupon ? [
                'code'        => $coupon->code,
                'label'       => static::discountLabel($coupon->type->value, (int) $coupon->value),
                'minSubtotal' => $coupon->min_subtotal ? (int) $coupon->min_subtotal : null,
                // Último día en que vale (expires_at es el día siguiente, ver createCoupon).
                'validUntil'  => $coupon->expires_at?->copy()->subDay()->format('d/m/Y'),
                'used'        => $coupon->used_count > 0,
            ] : null,
        ];
    }
}
