<?php

namespace App\Http\Controllers\Api;

use App\Actions\Marketing\PlayNavidadGameAction;
use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\NavidadGamePlay;
use App\Support\BusinessTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** Juego navideño de la tienda (público) y su resumen para el panel. */
class NavidadGameController extends Controller
{
    private const DEVICE_RULE = ['required', 'string', 'regex:/^[A-Za-z0-9-]{16,64}$/'];

    public function __construct(private PlayNavidadGameAction $game) {}

    /** GET /navidad/juego?device_id=… */
    public function status(Request $request): JsonResponse
    {
        $data = $request->validate(['device_id' => self::DEVICE_RULE]);

        return response()->json($this->game->status($data['device_id']));
    }

    /** POST /navidad/juego/tiro { device_id, hit } */
    public function shot(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_id' => self::DEVICE_RULE,
            'hit'       => ['required', 'boolean'],
        ]);

        try {
            return response()->json($this->game->shot($data['device_id'], (bool) $data['hit'], $request->ip()));
        } catch (RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'state'   => $this->game->status($data['device_id']),
            ], 422);
        }
    }

    /** GET /admin/navidad/juego — números de la campaña y últimos cupones entregados (staff). */
    public function summary(): JsonResponse
    {
        $campaign = PlayNavidadGameAction::campaign();
        $plays = NavidadGamePlay::where('campaign', $campaign);

        $coupons = Coupon::where('source', Coupon::SOURCE_NAVIDAD)
            ->whereIn('id', NavidadGamePlay::where('campaign', $campaign)->whereNotNull('coupon_id')->select('coupon_id'))
            ->latest()
            ->limit(100)
            ->get();

        return response()->json([
            'campaign'    => $campaign,
            'players'     => (clone $plays)->count(),
            'shots'       => (int) (clone $plays)->sum('attempts_used'),
            'winners'     => (clone $plays)->where('won', true)->count(),
            'couponsUsed' => Coupon::where('source', Coupon::SOURCE_NAVIDAD)
                ->whereIn('id', NavidadGamePlay::where('campaign', $campaign)->whereNotNull('coupon_id')->select('coupon_id'))
                ->where('used_count', '>', 0)
                ->count(),
            'coupons'     => $coupons->map(fn (Coupon $c) => [
                'code'       => $c->code,
                'label'      => PlayNavidadGameAction::discountLabel($c->type->value, (int) $c->value),
                'createdAt'  => BusinessTime::format($c->created_at),
                'validUntil' => $c->expires_at?->copy()->subDay()->format('d/m/Y'),
                'used'       => $c->used_count > 0,
            ]),
        ]);
    }
}
