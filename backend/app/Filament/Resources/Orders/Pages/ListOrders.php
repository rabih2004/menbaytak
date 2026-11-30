<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    public function getTabs(): array
    {
        $needsDriver = fn (Builder $query) => $query->active()->whereHas('delivery', fn ($d) => $d->where('status', DeliveryStatus::NeedsAdmin));

        return [
            'active' => Tab::make('Active')
                ->badge(Order::active()->count())
                ->modifyQueryUsing(fn (Builder $query) => $query->active()),
            'late' => Tab::make('Late')
                ->badge(Order::late()->count() ?: null)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->late()),
            'needs_driver' => Tab::make('Needs a driver')
                ->badge($needsDriver(Order::query())->count() ?: null)
                ->badgeColor('danger')
                ->modifyQueryUsing($needsDriver),
            'scheduled' => Tab::make('Scheduled')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', OrderStatus::Scheduled)->reorder('scheduled_for')),
            'delivered' => Tab::make('Delivered')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', OrderStatus::Delivered)),
            'problems' => Tab::make('Cancelled / failed')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', [OrderStatus::Cancelled, OrderStatus::Rejected, OrderStatus::Failed])),
            'all' => Tab::make('All'),
        ];
    }
}
