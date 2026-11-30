<?php

namespace App\Filament\Resources\Drivers\Tables;

use App\Enums\DriverStatus;
use App\Enums\KycStatus;
use App\Filament\Resources\Drivers\DriverActions;
use App\Models\Driver;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DriversTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('user.avatar')->label('Photo')->disk('public')->circular()->defaultImageUrl(fn () => 'https://ui-avatars.com/api/?background=FCD9BD&color=9A3412&name=D'),
                TextColumn::make('user.name')->label('Driver')->weight('semibold')
                    ->description(fn (Driver $r) => $r->user->phone)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))),
                TextColumn::make('status')->badge(),
                TextColumn::make('kyc_status')->label('KYC')->badge(),
                TextColumn::make('vehicle.type')->label('Vehicle')->badge()->color('gray')
                    ->description(fn (Driver $r) => $r->vehicle?->plate_number),
                TextColumn::make('zone.name')->label('Zone')->placeholder('—'),
                IconColumn::make('is_online')->label('Online')->boolean(),
                TextColumn::make('active_jobs')->label('Jobs'),
                TextColumn::make('rating_avg')->label('Rating')->formatStateUsing(fn ($state, Driver $r) => $r->rating_count ? number_format($state, 1).' ★' : '—')->sortable(),
                TextColumn::make('acceptance_rate')->label('Accept %')->suffix('%')->sortable(),
                TextColumn::make('cash_in_hand')->label('Cash held')->money('USD')->sortable()
                    ->color(fn (Driver $r) => $r->canTakeCashOrders() ? null : 'danger'),
                TextColumn::make('subscription.status')->label('Subscription')->badge(),
                TextColumn::make('deliveries_count')->label('Trips')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(DriverStatus::class)->multiple(),
                SelectFilter::make('kyc_status')->options(KycStatus::class),
                SelectFilter::make('zone')->relationship('zone', 'slug'),
                TernaryFilter::make('is_online'),
                TernaryFilter::make('background_checked'),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([
                    DriverActions::approve(),
                    DriverActions::reject(),
                    DriverActions::settleCash(),
                    DriverActions::suspend(),
                    DriverActions::reinstate(),
                    EditAction::make(),
                ]),
            ]);
    }
}
