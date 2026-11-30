<?php

namespace App\Filament\Resources\Kitchens\Tables;

use App\Enums\KitchenStatus;
use App\Filament\Resources\Kitchens\KitchenActions;
use App\Filament\Support\Translatable;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class KitchensTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('logo')->disk('public')->circular()->defaultImageUrl(asset('favicon.svg')),
                TextColumn::make('name')
                    ->searchable(query: Translatable::search('name'))
                    ->weight('semibold')
                    ->description(fn ($record) => $record->owner?->name.' · '.$record->owner?->phone),
                TextColumn::make('zone.name')->label('Zone')->badge()->color('gray')->placeholder('Outside zones'),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('subscription.plan.name')->label('Plan')->placeholder('—'),
                TextColumn::make('subscription.status')->label('Subscription')->badge(),
                TextColumn::make('rating_avg')->label('Rating')
                    ->formatStateUsing(fn ($state, $record) => $record->rating_count ? number_format($state, 1).' ★ ('.$record->rating_count.')' : 'New')
                    ->sortable(),
                TextColumn::make('orders_count')->label('Orders')->numeric()->sortable(),
                IconColumn::make('is_paused')->label('Paused')->boolean()->trueColor('danger')->falseColor('success')
                    ->trueIcon('heroicon-o-pause-circle')->falseIcon('heroicon-o-play-circle'),
                ToggleColumn::make('is_featured')->label('Featured'),
                TextColumn::make('submitted_at')->dateTime('d M Y')->sortable()->toggleable(),
                TextColumn::make('created_at')->dateTime('d M Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(KitchenStatus::class)->multiple(),
                SelectFilter::make('zone')->relationship('zone', 'slug'),
                TernaryFilter::make('is_featured'),
                TernaryFilter::make('is_paused'),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([
                    KitchenActions::approve(),
                    KitchenActions::reject(),
                    KitchenActions::suspend(),
                    KitchenActions::reinstate(),
                    EditAction::make(),
                ]),
            ]);
    }
}
