<?php

namespace App\Filament\Resources\ContentPages;

use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\ContentPages\Pages\ManageContentPages;
use App\Filament\Support\Translatable;
use App\Models\Page;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Terms per party, privacy policy, code of conduct, consents — served at /api/v1/pages/{slug}. */
class ContentPageResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'content';

    protected static ?string $model = Page::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentDuplicate;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Content;

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'Legal page';

    protected static ?string $slug = 'legal-pages';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('slug')->required()->unique(ignoreRecord: true)->alphaDash(),
            Select::make('audience')->options(['all' => 'Everyone', 'customer' => 'Customers', 'kitchen' => 'Kitchens', 'driver' => 'Drivers'])->default('all'),
            Translatable::make('title', 'Title'),
            Translatable::make('body', 'Body', 'rich'),
            Toggle::make('is_published'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->weight('semibold'),
                TextColumn::make('slug')->fontFamily('mono')->color('gray'),
                TextColumn::make('audience')->badge(),
                IconColumn::make('is_published')->boolean(),
                TextColumn::make('updated_at')->since(),
            ])
            ->recordActions([EditAction::make()->modalWidth(Width::FiveExtraLarge)]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageContentPages::route('/')];
    }
}
