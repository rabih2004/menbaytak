<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Categories\Pages\ManageCategories;
use App\Filament\Support\Translatable;
use App\Models\Category;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Global categories (Main dishes, Desserts, Mouneh...) and seasonal collections (Ramadan, Eid). */
class CategoryResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'catalogue';

    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Catalogue;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Translatable::make('name', 'Name'),
            TextInput::make('slug')->required()->unique(ignoreRecord: true)->alphaDash(),
            TextInput::make('icon')->helperText('Icon key used by the apps (e.g. cake, jar, leaf).'),
            FileUpload::make('image')->image()->disk('public')->directory('categories'),
            TextInput::make('sort')->numeric()->default(0),
            Toggle::make('is_active')->default(true),
            Toggle::make('is_seasonal')->live()->helperText('Seasonal collections show only between their dates.'),
            DateTimePicker::make('starts_at')->visible(fn (Get $get) => $get('is_seasonal')),
            DateTimePicker::make('ends_at')->visible(fn (Get $get) => $get('is_seasonal'))->after('starts_at'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                ImageColumn::make('image')->disk('public')->circular(),
                TextColumn::make('name')->searchable(query: Translatable::search('name'))->weight('semibold'),
                TextColumn::make('slug')->color('gray'),
                TextColumn::make('dishes_count')->counts('dishes')->label('Dishes')->badge(),
                IconColumn::make('is_seasonal')->boolean(),
                TextColumn::make('starts_at')->dateTime('d M Y')->placeholder('—'),
                TextColumn::make('ends_at')->dateTime('d M Y')->placeholder('—'),
                IconColumn::make('is_active')->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active'),
                TernaryFilter::make('is_seasonal'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCategories::route('/'),
        ];
    }
}
