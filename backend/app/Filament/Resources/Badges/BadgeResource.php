<?php

namespace App\Filament\Resources\Badges;

use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Badges\Pages\ManageBadges;
use App\Filament\Support\Translatable;
use App\Models\Badge;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Trust badges: Verified, Kitchen inspected, Background checked, Top rated, Fast preparer. */
class BadgeResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'catalogue';

    protected static ?string $model = Badge::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Catalogue;

    protected static ?int $navigationSort = 7;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Translatable::make('name', 'Name'),
            Translatable::make('description', 'Description', 'textarea', required: false),
            TextInput::make('slug')->required()->unique(ignoreRecord: true)->alphaDash()->disabledOn('edit'),
            Select::make('audience')->options(['kitchen' => 'Kitchen', 'driver' => 'Driver'])->required(),
            TextInput::make('icon'),
            ColorPicker::make('color'),
            Toggle::make('is_automatic')->helperText('Granted and removed automatically from ratings and speed.'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ColorColumn::make('color'),
                TextColumn::make('name')->weight('semibold'),
                TextColumn::make('slug')->color('gray'),
                TextColumn::make('audience')->badge(),
                TextColumn::make('kitchens_count')->counts('kitchens')->label('Kitchens'),
                TextColumn::make('drivers_count')->counts('drivers')->label('Drivers'),
                IconColumn::make('is_automatic')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function canDelete($record): bool
    {
        return false; // badges are referenced by code
    }

    public static function getPages(): array
    {
        return ['index' => ManageBadges::route('/')];
    }
}
