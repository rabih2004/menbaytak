<?php

namespace App\Filament\Resources\Cuisines;

use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Cuisines\Pages\ManageCuisines;
use App\Filament\Support\Translatable;
use App\Models\Cuisine;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class CuisineResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'catalogue';

    protected static ?string $model = Cuisine::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Catalogue;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Translatable::make('name', 'Name'),
            TextInput::make('slug')->required()->unique(ignoreRecord: true)->alphaDash(),
            TextInput::make('sort')->numeric()->default(0),
            Toggle::make('is_active')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('name')->searchable(query: Translatable::search('name'))->weight('semibold'),
                TextColumn::make('slug')->color('gray'),
                TextColumn::make('kitchens_count')->counts('kitchens')->label('Kitchens')->badge(),
                IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCuisines::route('/')];
    }
}
