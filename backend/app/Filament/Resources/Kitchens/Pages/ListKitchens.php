<?php

namespace App\Filament\Resources\Kitchens\Pages;

use App\Enums\KitchenStatus;
use App\Filament\Resources\Kitchens\KitchenResource;
use App\Models\Kitchen;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListKitchens extends ListRecords
{
    protected static string $resource = KitchenResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add kitchen')->icon(Heroicon::OutlinedPlus),
        ];
    }

    public function getTabs(): array
    {
        $count = fn (KitchenStatus $status) => Kitchen::where('status', $status)->count();

        return [
            'pending' => Tab::make('Approval queue')
                ->badge($count(KitchenStatus::Pending))
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', KitchenStatus::Pending)->reorder('submitted_at')),
            'approved' => Tab::make('Live')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', KitchenStatus::Approved)),
            'paused' => Tab::make('Paused')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_paused', true)),
            'suspended' => Tab::make('Suspended / rejected')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', [KitchenStatus::Suspended, KitchenStatus::Rejected])),
            'all' => Tab::make('All'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return Kitchen::where('status', KitchenStatus::Pending)->exists() ? 'pending' : 'approved';
    }
}
