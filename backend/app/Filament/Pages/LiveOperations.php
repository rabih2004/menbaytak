<?php

namespace App\Filament\Pages;

use App\Filament\NavigationGroup;
use App\Models\Driver;
use App\Models\Order;
use App\Models\SearchLog;
use App\Models\Zone;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Admin live map: all online drivers, all active orders (late ones in red), zones,
 * and searches that found no kitchen (unmet demand).
 */
class LiveOperations extends Page
{
    protected string $view = 'filament.pages.live-operations';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeEuropeAfrica;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Operations;

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Live map';

    public function getTitle(): string
    {
        return __('Live map');
    }

    public static function getNavigationLabel(): string
    {
        return __('Live map');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user && ($user->hasRole('super_admin') || $user->can('live_operations'));
    }

    public function refreshMap(): void
    {
        $this->dispatch('map-data', data: $this->getMapData());
    }

    /** Polled by the page every 15 s. */
    public function getMapData(): array
    {
        $drivers = Driver::online()
            ->with('user:id,name', 'vehicle')
            ->whereNotNull('lat')
            ->get()
            ->map(fn (Driver $d) => [
                'id' => $d->id,
                'name' => $d->user->name,
                'lat' => $d->lat,
                'lng' => $d->lng,
                'busy' => $d->active_jobs > 0,
                'stale' => $d->location_updated_at?->lt(now()->subMinutes(3)) ?? true,
                'vehicle' => $d->vehicle?->type?->value,
                'cash' => (float) $d->cash_in_hand,
                'url' => route('filament.admin.resources.drivers.view', $d),
            ]);

        $orders = Order::active()
            ->with('kitchen:id,name,lat,lng', 'delivery:id,order_id,status,driver_id')
            ->get()
            ->map(fn (Order $o) => [
                'id' => $o->id,
                'number' => $o->number,
                'status' => $o->status->getLabel(),
                'late' => (bool) $o->estimated_delivery_at?->isPast(),
                'needs_driver' => $o->delivery?->status?->value === 'needs_admin',
                'kitchen' => ['name' => $o->kitchen->name, 'lat' => $o->kitchen->lat, 'lng' => $o->kitchen->lng],
                'dropoff' => $o->lat ? ['lat' => $o->lat, 'lng' => $o->lng] : null,
                'driver_id' => $o->delivery?->driver_id,
                'url' => route('filament.admin.resources.orders.view', $o),
            ]);

        $unmet = SearchLog::where('results_count', 0)->where('created_at', '>=', now()->subDays(7))
            ->whereNotNull('lat')->limit(500)->get(['lat', 'lng'])
            ->map(fn ($s) => [$s->lat, $s->lng]);

        return [
            'drivers' => $drivers,
            'orders' => $orders,
            'unmet' => $unmet,
            'zones' => Zone::active()->get()->map(fn (Zone $z) => ['name' => $z->name, 'color' => $z->color, 'polygon' => $z->polygon]),
            'counts' => [
                'drivers' => $drivers->count(),
                'free' => $drivers->where('busy', false)->count(),
                'orders' => $orders->count(),
                'late' => $orders->where('late', true)->count(),
                'needs_driver' => $orders->where('needs_driver', true)->count(),
            ],
            'at' => now()->format('H:i:s'),
        ];
    }
}
