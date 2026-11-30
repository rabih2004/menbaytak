<?php

namespace App\Filament\Resources\Faqs;

use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Faqs\Pages\ManageFaqs;
use App\Filament\Support\Translatable;
use App\Models\Faq;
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

class FaqResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'content';

    protected static ?string $model = Faq::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Content;

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'FAQ';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('audience')->options(['customer' => 'Customers', 'kitchen' => 'Kitchens', 'driver' => 'Drivers'])->required()->default('customer'),
            TextInput::make('sort')->numeric()->default(0),
            Translatable::make('question', 'Question'),
            Translatable::make('answer', 'Answer', 'textarea'),
            Toggle::make('is_active')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('question')->searchable(query: Translatable::search('question'))->wrap()->weight('semibold'),
                TextColumn::make('audience')->badge(),
                IconColumn::make('is_active')->boolean(),
            ])
            ->filters([SelectFilter::make('audience')->options(['customer' => 'Customers', 'kitchen' => 'Kitchens', 'driver' => 'Drivers'])])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageFaqs::route('/')];
    }
}
