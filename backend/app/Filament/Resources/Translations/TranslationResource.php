<?php

namespace App\Filament\Resources\Translations;

use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Translations\Pages\ManageTranslations;
use App\Filament\Support\Translatable;
use App\Models\Translation;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Cache;
use UnitEnum;

/** App texts in Arabic and English, served to the mobile apps via /api/v1/meta. */
class TranslationResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'content';

    protected static ?string $model = Translation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLanguage;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Content;

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'App text';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('group')->required()->default('app'),
            TextInput::make('key')->required()->helperText('e.g. home.greeting'),
            Translatable::make('text', 'Text', 'textarea'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('key')->searchable()->fontFamily('mono'),
                TextColumn::make('text')->searchable(query: Translatable::search('text'))->wrap(),
                TextColumn::make('group')->badge()->color('gray'),
            ])
            ->recordActions([
                EditAction::make()->after(fn () => Cache::forget('meta:ar') && Cache::forget('meta:en')),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTranslations::route('/')];
    }
}
