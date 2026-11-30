<?php

namespace App\Filament\Resources\FeatureFlags;

use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\FeatureFlags\Pages\ManageFeatureFlags;
use App\Models\FeatureFlag;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Revenue and product switches that exist in the data model but are off at launch. */
class FeatureFlagResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'settings';

    protected static ?string $model = FeatureFlag::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Settings;

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'Feature switch';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('key')->required()->unique(ignoreRecord: true)->alphaDash()->disabledOn('edit'),
            TextInput::make('description'),
            Toggle::make('enabled'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('key')->fontFamily('mono')->weight('semibold'),
                TextColumn::make('description')->wrap()->color('gray'),
                ToggleColumn::make('enabled'),
                TextColumn::make('updated_at')->since(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageFeatureFlags::route('/')];
    }
}
