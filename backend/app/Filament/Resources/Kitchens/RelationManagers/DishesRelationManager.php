<?php

namespace App\Filament\Resources\Kitchens\RelationManagers;

use App\Filament\Support\Translatable;
use App\Models\Dish;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Menu moderation: admins can hide a dish but never edit what the cook wrote. */
class DishesRelationManager extends RelationManager
{
    protected static string $relationship = 'dishes';

    protected static ?string $title = 'Menu';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['category', 'allergens']))
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->searchable(query: Translatable::search('name'))->weight('semibold')
                    ->description(fn (Dish $r) => $r->category?->name),
                TextColumn::make('price')->money('USD')->sortable(),
                TextColumn::make('serves')->suffix(' ppl'),
                TextColumn::make('daily_capacity')->label('Per day')->placeholder('∞'),
                TextColumn::make('allergens.name')->label('Allergens')->badge()->color('warning')->placeholder('None declared'),
                IconColumn::make('is_available')->label('Available')->boolean(),
                TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) {
                    'active' => 'success', 'hidden' => 'gray', default => 'danger',
                }),
                TextColumn::make('orders_count')->label('Sold')->numeric()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['active' => 'Active', 'hidden' => 'Hidden by moderator', 'rejected' => 'Rejected']),
            ])
            ->recordActions([
                Action::make('hide')
                    ->label('Hide')
                    ->icon(Heroicon::OutlinedEyeSlash)
                    ->color('danger')
                    ->visible(fn (Dish $r) => $r->status === 'active')
                    ->requiresConfirmation()
                    ->action(fn (Dish $r) => $r->update(['status' => 'hidden'])),
                Action::make('restore')
                    ->label('Show')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('success')
                    ->visible(fn (Dish $r) => $r->status !== 'active')
                    ->action(fn (Dish $r) => $r->update(['status' => 'active'])),
            ]);
    }
}
