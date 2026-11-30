<?php

namespace App\Filament\Resources\Payments;

use App\Enums\PaymentMethod;
use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Models\Payment;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Every money-in event: order payments, subscription payments, manual records. Read-only. */
class PaymentResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'plans_finance';

    protected static ?string $model = Payment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Finance;

    protected static ?int $navigationSort = 6;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['payable', 'user', 'recordedBy']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('payable_type')->label('For')->badge(),
                TextColumn::make('payable.number')->label('Reference')->fontFamily('mono'),
                TextColumn::make('method')->badge(),
                TextColumn::make('amount')->money('USD')->weight('bold'),
                TextColumn::make('status')->badge()->color(fn (string $state) => $state === 'succeeded' ? 'success' : ($state === 'failed' ? 'danger' : 'warning')),
                TextColumn::make('exchange_rate')->label('Rate')->numeric(0)->placeholder('—'),
                TextColumn::make('receipt_number')->placeholder('—')->fontFamily('mono'),
                TextColumn::make('provider_reference')->label('Provider ref')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('recordedBy.name')->label('Recorded by')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('method')->options(PaymentMethod::class),
                SelectFilter::make('payable_type')->label('For')->options(['order' => 'Orders', 'invoice' => 'Subscriptions']),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListPayments::route('/')];
    }
}
