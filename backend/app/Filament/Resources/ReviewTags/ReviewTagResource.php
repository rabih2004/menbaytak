<?php

namespace App\Filament\Resources\ReviewTags;

use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\ReviewTags\Pages\ManageReviewTags;
use App\Filament\Support\Translatable;
use App\Models\ReviewTag;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Quick tags shown after delivery ("Tastes like home", "On time"...). */
class ReviewTagResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'catalogue';

    protected static ?string $model = ReviewTag::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHashtag;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Catalogue;

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Translatable::make('name', 'Name'),
            TextInput::make('slug')->required()->unique(ignoreRecord: true)->alphaDash(),
            Select::make('target')->options(['kitchen' => 'Kitchen', 'driver' => 'Driver', 'customer' => 'Customer'])->required(),
            Select::make('sentiment')->options(['positive' => 'Positive', 'negative' => 'Negative'])->required()->default('positive'),
            Toggle::make('is_active')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable(query: Translatable::search('name'))->weight('semibold'),
                TextColumn::make('target')->badge(),
                TextColumn::make('sentiment')->badge()->color(fn (string $state) => $state === 'positive' ? 'success' : 'danger'),
                IconColumn::make('is_active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('target')->options(['kitchen' => 'Kitchen', 'driver' => 'Driver', 'customer' => 'Customer']),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageReviewTags::route('/')];
    }
}
