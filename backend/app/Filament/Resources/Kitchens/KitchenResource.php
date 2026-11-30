<?php

namespace App\Filament\Resources\Kitchens;

use App\Enums\KitchenStatus;
use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Kitchens\Pages\CreateKitchen;
use App\Filament\Resources\Kitchens\Pages\EditKitchen;
use App\Filament\Resources\Kitchens\Pages\ListKitchens;
use App\Filament\Resources\Kitchens\Pages\ViewKitchen;
use App\Filament\Resources\Kitchens\RelationManagers\DishesRelationManager;
use App\Filament\Resources\Kitchens\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\Kitchens\RelationManagers\OrdersRelationManager;
use App\Filament\Resources\Kitchens\Schemas\KitchenForm;
use App\Filament\Resources\Kitchens\Schemas\KitchenInfolist;
use App\Filament\Resources\Kitchens\Tables\KitchensTable;
use App\Models\Kitchen;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class KitchenResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'kitchens';

    protected static ?string $model = Kitchen::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Kitchens;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return KitchenForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return KitchenInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return KitchensTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            DocumentsRelationManager::class,
            DishesRelationManager::class,
            OrdersRelationManager::class,
        ];
    }

    /** Pending approvals show as a badge in the sidebar. */
    public static function getNavigationBadge(): ?string
    {
        $pending = Kitchen::where('status', KitchenStatus::Pending)->count();

        return $pending ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name->ar', 'name->en', 'slug', 'phone', 'area'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->name;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['owner', 'zone', 'subscription.plan'])
            ->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListKitchens::route('/'),
            'create' => CreateKitchen::route('/create'),
            'view' => ViewKitchen::route('/{record}'),
            'edit' => EditKitchen::route('/{record}/edit'),
        ];
    }
}
