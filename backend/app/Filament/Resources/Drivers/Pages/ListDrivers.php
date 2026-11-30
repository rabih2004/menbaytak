<?php

namespace App\Filament\Resources\Drivers\Pages;

use App\Enums\DriverStatus;
use App\Filament\Resources\Drivers\DriverResource;
use App\Models\Driver;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListDrivers extends ListRecords
{
    protected static string $resource = DriverResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add driver')->icon(Heroicon::OutlinedPlus),
        ];
    }

    public function getTabs(): array
    {
        return [
            'review' => Tab::make('KYC review queue')
                ->badge(Driver::where('status', DriverStatus::PendingReview)->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', DriverStatus::PendingReview)->reorder('updated_at')),
            'online' => Tab::make('Online now')
                ->badge(Driver::online()->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_online', true)),
            'approved' => Tab::make('Approved')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', DriverStatus::Approved)),
            'cash' => Tab::make('Over cash limit')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereRaw('cash_in_hand >= COALESCE(cash_limit, ?)', [config('menbaytak.dispatch.default_cash_limit')])),
            'onboarding' => Tab::make('Onboarding')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', DriverStatus::Onboarding)),
            'suspended' => Tab::make('Suspended / rejected')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', [DriverStatus::Suspended, DriverStatus::Rejected])),
            'all' => Tab::make('All'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return Driver::where('status', DriverStatus::PendingReview)->exists() ? 'review' : 'approved';
    }
}
