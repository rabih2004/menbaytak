<?php

namespace App\Filament\Resources\Drivers\RelationManagers;

use App\Models\Delivery;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DeliveriesRelationManager extends RelationManager
{
    protected static string $relationship = 'deliveries';

    protected static ?string $title = 'Trips';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('order.kitchen'))
            ->defaultSort('assigned_at', 'desc')
            ->columns([
                TextColumn::make('order.number')->label('Order')->fontFamily('mono'),
                TextColumn::make('order.kitchen.name')->label('Kitchen'),
                TextColumn::make('status')->badge(),
                TextColumn::make('fee')->money('USD'),
                TextColumn::make('distance_km')->suffix(' km'),
                TextColumn::make('cash_to_collect')->label('Cash')->money('USD'),
                TextColumn::make('assigned_at')->dateTime('d M H:i'),
                TextColumn::make('duration')->label('Pickup → drop')
                    ->state(fn (Delivery $r) => $r->picked_up_at && $r->delivered_at ? $r->picked_up_at->diffInMinutes($r->delivered_at).' min' : '—'),
            ])
            ->recordActions([
                Action::make('order')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->label('Order')
                    ->url(fn (Delivery $r) => route('filament.admin.resources.orders.view', $r->order_id)),
            ]);
    }
}
