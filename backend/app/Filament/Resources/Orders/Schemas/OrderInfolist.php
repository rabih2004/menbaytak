<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Enums\OrderStatus;
use App\Models\Order;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class OrderInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Grid::make(1)->columnSpan(2)->schema([
                Section::make(fn (Order $r) => "Order {$r->number}")
                    ->columns(4)
                    ->schema([
                        TextEntry::make('status')->badge(),
                        TextEntry::make('fulfilment')->badge(),
                        TextEntry::make('payment_method')->badge(),
                        TextEntry::make('payment_status')->badge(),
                        TextEntry::make('kitchen.name')->label('Kitchen')
                            ->url(fn (Order $r) => route('filament.admin.resources.kitchens.view', $r->kitchen_id)),
                        TextEntry::make('customer.name')->label('Customer'),
                        TextEntry::make('customer.phone')->label('Phone')->copyable(),
                        TextEntry::make('source')->badge()->color('gray'),
                        TextEntry::make('notes')->columnSpanFull()->placeholder('No notes to the cook'),
                        TextEntry::make('cancel_reason')->columnSpanFull()->color('danger')->visible(fn (Order $r) => (bool) $r->cancel_reason),
                    ]),

                Section::make('Items')->schema([
                    RepeatableEntry::make('items')
                        ->hiddenLabel()
                        ->table([
                            TableColumn::make('Dish'),
                            TableColumn::make('Options'),
                            TableColumn::make('Qty'),
                            TableColumn::make('Unit'),
                            TableColumn::make('Total'),
                        ])
                        ->schema([
                            TextEntry::make('name'),
                            TextEntry::make('options')->state(fn ($record) => $record->options->map(fn ($o) => "{$o->option_name}: {$o->value_name}")->implode(', ') ?: '—'),
                            TextEntry::make('quantity'),
                            TextEntry::make('unit_price')->money('USD'),
                            TextEntry::make('line_total')->money('USD'),
                        ]),
                ]),

                Section::make('Timeline')->schema([
                    RepeatableEntry::make('statusHistory')
                        ->hiddenLabel()
                        ->table([
                            TableColumn::make('Time'),
                            TableColumn::make('Step'),
                            TableColumn::make('By'),
                            TableColumn::make('Note'),
                        ])
                        ->schema([
                            TextEntry::make('created_at')->dateTime('d M H:i:s'),
                            TextEntry::make('to_status')->state(fn ($record) => $record->event
                                ? str($record->event)->replace('_', ' ')->ucfirst()
                                : OrderStatus::from($record->to_status)->getLabel())->badge()->color(fn ($record) => $record->event ? 'gray' : 'primary'),
                            TextEntry::make('actor_type')->badge()->placeholder('—'),
                            TextEntry::make('note')->placeholder('—'),
                        ]),
                ]),
            ]),

            Grid::make(1)->columnSpan(1)->schema([
                Section::make('Money')->columns(2)->schema([
                    TextEntry::make('subtotal')->money('USD'),
                    TextEntry::make('discount')->money('USD')->helperText(fn (Order $r) => $r->discount_funded_by ? "Funded by {$r->discount_funded_by}" : null),
                    TextEntry::make('delivery_fee')->money('USD'),
                    TextEntry::make('tip')->money('USD'),
                    TextEntry::make('total')->money('USD')->weight('bold')->size('lg'),
                    TextEntry::make('total_lbp')->label('Total LBP')->state(fn (Order $r) => $r->totalInLbp() ? number_format($r->totalInLbp()).' L.L.' : '—'),
                    TextEntry::make('platform_commission')->money('USD'),
                    TextEntry::make('coupon.code')->label('Coupon')->placeholder('—'),
                ]),

                Section::make('Delivery')->schema([
                    TextEntry::make('delivery.status')->label('Dispatch')->badge()->placeholder('Not a platform delivery'),
                    TextEntry::make('delivery.driver.user.name')->label('Driver')->placeholder('Unassigned'),
                    TextEntry::make('delivery.driver.user.phone')->label('Driver phone')->copyable()->placeholder('—'),
                    TextEntry::make('delivery.fee')->label('Driver fee')->money('USD'),
                    TextEntry::make('distance_km')->suffix(' km')->placeholder('—'),
                    TextEntry::make('address')->label('Address')
                        ->state(fn (Order $r) => collect($r->address_snapshot ?? [])->only(['area', 'street', 'building', 'floor', 'apartment', 'landmark'])->filter()->implode(' · ') ?: '—')
                        ->url(fn (Order $r) => $r->lat ? "https://maps.google.com/?q={$r->lat},{$r->lng}" : null, true),
                    TextEntry::make('estimated_ready_at')->dateTime('H:i')->placeholder('—'),
                    TextEntry::make('estimated_delivery_at')->label('ETA')->dateTime('H:i')->placeholder('—'),
                    TextEntry::make('gps_points')->label('GPS trail points')->state(fn (Order $r) => $r->delivery?->locations()->count() ?? 0),
                ]),

                Section::make('Refunds')->visible(fn (Order $r) => $r->refunds()->exists())->schema([
                    RepeatableEntry::make('refunds')->hiddenLabel()->schema([
                        TextEntry::make('amount')->money('USD'),
                        TextEntry::make('status')->badge(),
                        TextEntry::make('reason'),
                    ]),
                ]),
            ]),
        ]);
    }
}
