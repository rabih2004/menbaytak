<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Enums\DeliveryStatus;
use App\Enums\WalletType;
use App\Models\Delivery;
use App\Services\Ledger\Ledger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Earnings by day and week, trip history, ratings and cash balance. */
class EarningsController extends DriverController
{
    public function summary(Request $request, Ledger $ledger): JsonResponse
    {
        $driver = $this->driver($request);

        $base = Delivery::where('driver_id', $driver->id)->where('deliveries.status', DeliveryStatus::Delivered)
            ->join('orders', 'orders.id', '=', 'deliveries.order_id');

        $period = fn ($from) => (clone $base)->where('deliveries.delivered_at', '>=', $from)
            ->selectRaw('COUNT(*) AS trips, COALESCE(SUM(deliveries.fee), 0) AS fees, COALESCE(SUM(orders.tip), 0) AS tips, COALESCE(SUM(deliveries.distance_km), 0) AS km')
            ->first();

        $daily = (clone $base)->where('deliveries.delivered_at', '>=', now()->subDays(13)->startOfDay())
            ->selectRaw('DATE(deliveries.delivered_at) AS day, COUNT(*) AS trips, SUM(deliveries.fee + orders.tip) AS earned')
            ->groupBy('day')->orderBy('day')->get();

        $shape = fn ($r) => [
            'trips' => (int) $r->trips,
            'fees' => round((float) $r->fees, 2),
            'tips' => round((float) $r->tips, 2),
            'total' => round((float) $r->fees + (float) $r->tips, 2),
            'distance_km' => round((float) $r->km, 1),
        ];

        return response()->json(['data' => [
            'today' => $shape($period(now()->startOfDay())),
            'week' => $shape($period(now()->startOfWeek())),
            'month' => $shape($period(now()->startOfMonth())),
            'daily' => $daily,
            'rating' => $driver->rating_count >= 5 ? round($driver->rating_avg, 2) : null,
            'acceptance_rate' => $driver->acceptance_rate,
            'completion_rate' => $driver->completion_rate,
            'cash' => [
                'in_hand' => (float) $driver->cash_in_hand,
                'limit' => $driver->effectiveCashLimit(),
                'can_take_cash' => $driver->canTakeCashOrders(),
                'settle_methods' => ['whish', 'omt', 'office'],
            ],
            'online_earnings_balance' => (float) $ledger->wallet($driver, WalletType::DriverEarnings)->balance,
        ]]);
    }

    public function trips(Request $request): JsonResponse
    {
        $driver = $this->driver($request);

        $trips = $driver->deliveries()
            ->with('order:id,number,tip,payment_method,kitchen_id,delivered_at,status', 'order.kitchen:id,name,area')
            ->latest('assigned_at')
            ->paginate(30);

        return response()->json($trips->through(fn (Delivery $d) => [
            'id' => $d->id,
            'order_number' => $d->order->number,
            'kitchen' => $d->order->kitchen->name,
            'status' => $d->status->toArray(),
            'fee' => (float) $d->fee,
            'tip' => (float) $d->order->tip,
            'distance_km' => $d->distance_km,
            'cash_collected' => (float) $d->cash_to_collect,
            'assigned_at' => $d->assigned_at?->toIso8601String(),
            'delivered_at' => $d->delivered_at?->toIso8601String(),
        ]));
    }
}
