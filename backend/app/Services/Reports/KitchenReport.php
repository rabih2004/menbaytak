<?php

namespace App\Services\Reports;

use App\Enums\OrderStatus;
use App\Models\Kitchen;
use App\Models\OrderItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sales and order count by day/week/month, average order value, top dishes, peak hours,
 * cancellation and rejection rate, rating trend, repeat-customer rate.
 */
class KitchenReport
{
    public function build(Kitchen $kitchen, Carbon $from, Carbon $to, string $group = 'day', bool $full = true): array
    {
        $orders = $kitchen->orders()->whereBetween('created_at', [$from, $to]);
        $delivered = (clone $orders)->where('status', OrderStatus::Delivered);

        $totalOrders = (clone $orders)->count();
        $deliveredCount = (clone $delivered)->count();
        $sales = (float) (clone $delivered)->sum('subtotal');

        $format = match ($group) {
            'week' => '%x-W%v',
            'month' => '%Y-%m',
            default => '%Y-%m-%d',
        };

        $series = (clone $delivered)
            ->selectRaw("DATE_FORMAT(created_at, '{$format}') AS period, COUNT(*) AS orders, SUM(subtotal) AS sales")
            ->groupBy('period')->orderBy('period')
            ->get()
            ->map(fn ($r) => ['period' => $r->period, 'orders' => (int) $r->orders, 'sales' => round((float) $r->sales, 2)]);

        $summary = [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'orders' => $totalOrders,
            'delivered' => $deliveredCount,
            'sales' => round($sales, 2),
            'average_order_value' => $deliveredCount ? round($sales / $deliveredCount, 2) : 0,
            'series' => $series,
        ];

        if (! $full) {
            return $summary + ['is_basic' => true];
        }

        $rejected = (clone $orders)->where('status', OrderStatus::Rejected)->count();
        $cancelled = (clone $orders)->where('status', OrderStatus::Cancelled)->count();

        $topDishes = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.kitchen_id', $kitchen->id)
            ->where('orders.status', OrderStatus::Delivered)
            ->whereBetween('orders.created_at', [$from, $to])
            ->groupBy('order_items.dish_id')
            ->selectRaw('order_items.dish_id, MAX(order_items.name) AS name, SUM(order_items.quantity) AS qty, SUM(order_items.line_total) AS revenue')
            ->orderByDesc('qty')
            ->limit(10)
            ->get()
            ->map(fn ($r) => [
                'dish_id' => $r->dish_id,
                'name' => json_decode($r->name, true)[app()->getLocale()] ?? json_decode($r->name, true)['ar'] ?? '',
                'quantity' => (int) $r->qty,
                'revenue' => round((float) $r->revenue, 2),
            ]);

        $peakHours = (clone $delivered)
            ->selectRaw('HOUR(created_at) AS hour, COUNT(*) AS orders')
            ->groupBy('hour')->orderBy('hour')
            ->pluck('orders', 'hour');

        $customers = (clone $delivered)->select('customer_id', DB::raw('COUNT(*) AS n'))->groupBy('customer_id')->get();
        $repeat = $customers->where('n', '>', 1)->count();

        $ratingTrend = $kitchen->reviews()->visible()
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw("DATE_FORMAT(created_at, '{$format}') AS period, ROUND(AVG(rating), 2) AS rating, COUNT(*) AS count")
            ->groupBy('period')->orderBy('period')
            ->get();

        $acceptSeconds = (clone $orders)->whereNotNull('accepted_at')
            ->selectRaw('AVG(TIMESTAMPDIFF(SECOND, created_at, accepted_at)) AS s')->value('s');

        return $summary + [
            'is_basic' => false,
            'rejection_rate' => $totalOrders ? round($rejected / $totalOrders * 100, 1) : 0,
            'cancellation_rate' => $totalOrders ? round($cancelled / $totalOrders * 100, 1) : 0,
            'average_accept_seconds' => $acceptSeconds ? (int) $acceptSeconds : null,
            'customers' => $customers->count(),
            'repeat_customer_rate' => $customers->count() ? round($repeat / $customers->count() * 100, 1) : 0,
            'top_dishes' => $topDishes,
            'peak_hours' => $peakHours,
            'rating_trend' => $ratingTrend,
        ];
    }
}
