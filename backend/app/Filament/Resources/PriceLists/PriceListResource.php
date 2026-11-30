<?php

namespace App\Filament\Resources\PriceLists;

use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\PriceLists\Pages\CreatePriceList;
use App\Filament\Resources\PriceLists\Pages\EditPriceList;
use App\Filament\Resources\PriceLists\Pages\ListPriceLists;
use App\Filament\Resources\PriceLists\RelationManagers\ItemsRelationManager;
use App\Models\PriceList;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Contract prices for business accounts, with optional quantity tiers and a default discount. */
class PriceListResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'price_lists';

    protected static ?string $model = PriceList::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Pricing;

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Price list')->columns(3)->columnSpanFull()->schema([
                TextInput::make('name')->required()->maxLength(150)->columnSpan(2),
                TextInput::make('currency')->default('USD')->required()->length(3),
                TextInput::make('default_discount_percent')
                    ->label('Default discount %')
                    ->numeric()->minValue(0)->maxValue(100)->default(0)->suffix('%')
                    ->helperText('Applied to products that have no price on this list. 0 = catalogue price.'),
                DatePicker::make('valid_from'),
                DatePicker::make('valid_to')->afterOrEqual('valid_from'),
                Toggle::make('is_active')->label('Active')->default(true),
                Textarea::make('notes')->rows(2)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->weight('bold'),
                TextColumn::make('default_discount_percent')->label('Default discount')->suffix('%'),
                TextColumn::make('items_count')->counts('items')->label('Prices'),
                TextColumn::make('companies_count')->counts('companies')->label('Accounts'),
                TextColumn::make('valid_from')->date()->placeholder('—'),
                TextColumn::make('valid_to')->date()->placeholder('—'),
                ToggleColumn::make('is_active')->label('Active'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [ItemsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPriceLists::route('/'),
            'create' => CreatePriceList::route('/create'),
            'edit' => EditPriceList::route('/{record}/edit'),
        ];
    }
}
