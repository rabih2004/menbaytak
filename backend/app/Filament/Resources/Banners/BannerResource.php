<?php

namespace App\Filament\Resources\Banners;

use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Banners\Pages\CreateBanner;
use App\Filament\Resources\Banners\Pages\EditBanner;
use App\Filament\Resources\Banners\Pages\ListBanners;
use App\Filament\Support\Translatable;
use App\Models\Banner;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Home-feed banners, optionally per zone. Paid banners are a later revenue line. */
class BannerResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'content';

    protected static ?string $model = Banner::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Content;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            FileUpload::make('image')->image()->disk('public')->directory('banners')->required()->imageAspectRatio('16:7')->columnSpanFull(),
            Translatable::make('title', 'Title'),
            Translatable::make('subtitle', 'Subtitle', required: false),
            Select::make('link_type')->options(['kitchen' => 'Kitchen', 'dish' => 'Dish', 'category' => 'Category', 'url' => 'Web link'])->placeholder('No link'),
            TextInput::make('link_value')->helperText('Kitchen slug, dish id, category slug or URL.'),
            Select::make('zone_id')->relationship('zone', 'slug')->placeholder('All zones'),
            TextInput::make('sort')->numeric()->default(0),
            DateTimePicker::make('starts_at'),
            DateTimePicker::make('ends_at')->after('starts_at'),
            Toggle::make('is_active')->default(true),
            Toggle::make('is_paid')->label('Paid placement'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                ImageColumn::make('image')->disk('public')->imageHeight(48),
                TextColumn::make('title')->weight('semibold')->description(fn (Banner $r) => $r->subtitle),
                TextColumn::make('zone.name')->label('Zone')->placeholder('All'),
                TextColumn::make('link_type')->badge()->placeholder('—'),
                TextColumn::make('ends_at')->dateTime('d M Y')->placeholder('No end'),
                ToggleColumn::make('is_active'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBanners::route('/'),
            'create' => CreateBanner::route('/create'),
            'edit' => EditBanner::route('/{record}/edit'),
        ];
    }
}
