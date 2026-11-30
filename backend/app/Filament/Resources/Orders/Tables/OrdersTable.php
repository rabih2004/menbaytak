<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Enums\Fulfilment;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Filament\Resources\Orders\OrderActions;
use App\Models\Order;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class OrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->poll('15s')
            ->recordClasses(fn (Order $r) => $r->estimated_delivery_at?->isPast() && in_array($r->status, OrderStatus::active(), true) ? 'bg-rose-50 dark:bg-rose-950/30' : null)
            ->columns([
                TextColumn::make('number')->searchable()->weight('bold')->fontFamily('mono')->copyable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('kitchen.name')->label('Kitchen')->limit(24),
                TextColumn::make('customer.name')->label('Customer')
                    ->description(fn (Order $r) => $r->customer?->phone)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))),
                TextColumn::make('fulfilment')->badge(),
                TextColumn::make('delivery.driver.user.name')->label('Driver')->placeholder('—')
                    ->description(fn (Order $r) => $r->delivery?->status?->getLabel()),
                TextColumn::make('total')->money('USD')->sortable()
                    ->description(fn (Order $r) => $r->payment_method->getLabel()),
                TextColumn::make('payment_status')->badge()->toggleable(),
                TextColumn::make('scheduled_for')->dateTime('d M H:i')->placeholder('Now')->toggleable(),
                TextColumn::make('estimated_delivery_at')->label('ETA')->time('H:i')->placeholder('—')
                    ->color(fn (Order $r) => $r->estimated_delivery_at?->isPast() && in_array($r->status, OrderStatus::active(), true) ? 'danger' : null),
                TextColumn::make('created_at')->label('Placed')->dateTime('d M H:i')->sortable()->since()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(OrderStatus::class)->multiple(),
                SelectFilter::make('fulfilment')->options(Fulfilment::class),
                SelectFilter::make('payment_method')->options(PaymentMethod::class),
                SelectFilter::make('payment_status')->options(PaymentStatus::class),
                SelectFilter::make('zone')->relationship('zone', 'slug'),
                SelectFilter::make('kitchen')->relationship('kitchen', 'slug')->searchable(),
                Filter::make('placed')
                    ->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
                        ->when($data['until'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([
                    OrderActions::assignDriver(),
                    OrderActions::cancel(),
                    OrderActions::refund(),
                ]),
            ]);
    }
}
