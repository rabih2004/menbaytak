<?php

namespace App\Filament\Resources\PriceLists\RelationManagers;

use App\Models\Dish;
use App\Models\PriceListItem;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

/** One row per product and quantity tier, e.g. 1+ at $4.00, 50+ at $3.60. */
class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Contract prices';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Select::make('dish_id')
                ->label('Product')
                ->required()
                ->searchable()
                ->getSearchResultsUsing(fn (string $search) => Dish::with('kitchen')
                    ->where(fn ($q) => $q->where('name->en', 'like', "%{$search}%")->orWhere('name->ar', 'like', "%{$search}%"))
                    ->limit(30)->get()
                    ->mapWithKeys(fn (Dish $d) => [$d->id => self::dishLabel($d)]))
                ->getOptionLabelUsing(fn ($value) => ($d = Dish::with('kitchen')->find($value)) ? self::dishLabel($d) : null)
                ->columnSpan(3),
            TextInput::make('min_quantity')->label('From quantity')->numeric()->integer()->minValue(1)->default(1)->required()
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, $get) => $rule
                    ->where('price_list_id', $this->getOwnerRecord()->id)
                    ->where('dish_id', $get('dish_id'))),
            TextInput::make('price')->label('Unit price')->numeric()->minValue(0)->prefix('$')->required(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('dish.kitchen'))
            ->defaultSort('dish_id')
            ->columns([
                TextColumn::make('dish.name')->label('Product')->searchable(query: fn ($query, string $search) => $query->whereHas('dish', fn ($q) => $q->where('name->en', 'like', "%{$search}%")->orWhere('name->ar', 'like', "%{$search}%"))),
                TextColumn::make('dish.kitchen.name')->label('Supplier'),
                TextColumn::make('dish.price')->label('Catalogue price')->money('USD')->color('gray'),
                TextColumn::make('min_quantity')->label('From qty'),
                TextColumn::make('price')->label('Contract price')->money('USD')->weight('bold'),
                TextColumn::make('saving')->label('Saving')
                    ->state(fn (PriceListItem $r) => $r->dish && (float) $r->dish->price > 0
                        ? round((1 - (float) $r->price / (float) $r->dish->price) * 100, 1).'%'
                        : '—'),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    protected static function dishLabel(Dish $d): string
    {
        return "{$d->name} — {$d->kitchen?->name} (".money($d->price).')';
    }
}
