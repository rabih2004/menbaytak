<?php

namespace App\Filament\Resources\ExchangeRates;

use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\ExchangeRates\Pages\ManageExchangeRates;
use App\Models\ExchangeRate;
use BackedEnum;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * USD is the base price; LBP is shown at the rate set here. Rates are append-only:
 * each order stores the rate it used, so history never changes.
 */
class ExchangeRateResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'pricing_zones';

    protected static ?string $model = ExchangeRate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Pricing;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('rate')->label('1 USD = ? LBP')->numeric()->required()->minValue(1)->suffix('LBP'),
            DateTimePicker::make('effective_at')->required()->default(now()),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('effective_at', 'desc')
            ->columns([
                TextColumn::make('base'),
                TextColumn::make('quote'),
                TextColumn::make('rate')->numeric(0)->weight('bold'),
                TextColumn::make('effective_at')->dateTime()->sortable(),
                TextColumn::make('setBy.name')->label('Set by')->placeholder('System'),
            ]);
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ManageExchangeRates::route('/')];
    }
}
