<?php

namespace App\Filament\Widgets;

use App\Enums\KitchenStatus;
use App\Enums\OrderStatus;
use App\Enums\TicketStatus;
use App\Models\Driver;
use App\Models\Kitchen;
use App\Models\Order;
use App\Models\Ticket;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

/** Live counters: orders now, online drivers, open kitchens, late orders, open tickets, today vs last week. */
class LiveStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '15s';

    protected function getColumns(): int
    {
        return 3;
    }

    protected function getStats(): array
    {
        $today = $this->dayTotals(now()->startOfDay(), now());
        $lastWeek = $this->dayTotals(now()->subWeek()->startOfDay(), now()->subWeek());
        $trend = $this->hourlyOrders();

        $change = fn (float $now, float $then) => $then > 0 ? round(($now - $then) / $then * 100) : null;
        $ordersChange = $change($today->orders, $lastWeek->orders);
        $gmvChange = $change((float) $today->gmv, (float) $lastWeek->gmv);

        $late = Order::late()->count();
        $openKitchens = Kitchen::listed()->where('is_paused', false)->with('hours')->get()->filter->isOpenAt()->count();
        $urgent = Ticket::where('status', TicketStatus::Open)->where('priority', 'urgent')->count();

        return [
            Stat::make('Orders in progress', Order::active()->count())
                ->description($today->orders.' today'.($ordersChange !== null ? " · {$this->signed($ordersChange)}% vs last week" : ''))
                ->descriptionIcon($ordersChange !== null && $ordersChange < 0 ? 'heroicon-m-arrow-trending-down' : 'heroicon-m-arrow-trending-up')
                ->chart($trend)
                ->color('primary')
                ->url(route('filament.admin.resources.orders.index', ['activeTab' => 'active'])),

            Stat::make('Gross order value today', money($today->gmv))
                ->description($gmvChange !== null ? "{$this->signed($gmvChange)}% vs same time last week" : 'No orders last week yet')
                ->color($gmvChange !== null && $gmvChange < 0 ? 'danger' : 'success'),

            Stat::make('Late orders', $late)
                ->description($late ? 'Past their delivery estimate' : 'Everything on time')
                ->descriptionIcon($late ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check-circle')
                ->color($late ? 'danger' : 'success')
                ->url(route('filament.admin.resources.orders.index', ['activeTab' => 'late'])),

            Stat::make('Drivers online', Driver::online()->count())
                ->description(Driver::online()->where('active_jobs', 0)->count().' free · '.Driver::online()->where('active_jobs', '>', 0)->count().' on a job')
                ->color('info')
                ->url(route('filament.admin.pages.live-operations')),

            Stat::make('Kitchens open now', $openKitchens)
                ->description(Kitchen::where('status', KitchenStatus::Pending)->count().' waiting for approval')
                ->color('warning')
                ->url(route('filament.admin.resources.kitchens.index')),

            Stat::make('Open tickets', Ticket::whereIn('status', [TicketStatus::Open, TicketStatus::Pending])->count())
                ->description($urgent ? "{$urgent} urgent (food safety)" : 'None urgent')
                ->color($urgent ? 'danger' : 'gray')
                ->url(route('filament.admin.resources.tickets.index')),
        ];
    }

    protected function dayTotals($from, $to): object
    {
        return Order::whereBetween('created_at', [$from, $to])
            ->whereNotIn('status', [OrderStatus::Cancelled, OrderStatus::Rejected])
            ->selectRaw('COUNT(*) AS orders, COALESCE(SUM(total), 0) AS gmv')
            ->first();
    }

    /** Orders per hour for the last 12 hours (sparkline). */
    protected function hourlyOrders(): array
    {
        $rows = Order::where('created_at', '>=', now()->subHours(11)->startOfHour())
            ->select(DB::raw("DATE_FORMAT(created_at, '%Y-%m-%d %H') AS h"), DB::raw('COUNT(*) AS n'))
            ->groupBy('h')
            ->pluck('n', 'h');

        return collect(range(11, 0))->map(fn ($i) => (int) ($rows[now()->subHours($i)->format('Y-m-d H')] ?? 0))->all();
    }

    protected function signed(int $n): string
    {
        return $n > 0 ? "+{$n}" : (string) $n;
    }
}
