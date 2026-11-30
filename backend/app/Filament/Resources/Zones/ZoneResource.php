<?php

namespace App\Filament\Resources\Zones;

use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Zones\Pages\CreateZone;
use App\Filament\Resources\Zones\Pages\EditZone;
use App\Filament\Resources\Zones\Pages\ListZones;
use App\Filament\Support\Translatable;
use App\Models\Zone;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Delivery zones drawn on the map, each with its own fee formula, surcharges and cash limit. */
class ZoneResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'pricing_zones';

    protected static ?string $model = Zone::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Pricing;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Area')->columnSpan(2)->schema([
                ViewField::make('polygon')
                    ->view('filament.forms.zone-map')
                    ->required()
                    ->rules(['array'])
                    ->hiddenLabel(),
            ]),
            Section::make('Zone')->columnSpan(1)->schema([
                Translatable::make('name', 'Name'),
                TextInput::make('slug')->required()->unique(ignoreRecord: true)->alphaDash(),
                TextInput::make('city')->required()->default('Beirut'),
                ColorPicker::make('color'),
                Toggle::make('is_active')->label('Open for orders')->default(true),
            ]),
            Section::make('Delivery fee = base + per km × road distance (clamped), plus surcharges')
                ->columnSpanFull()
                ->columns(4)
                ->schema([
                    TextInput::make('base_fee')->numeric()->prefix('$')->required(),
                    TextInput::make('per_km_fee')->numeric()->prefix('$')->suffix('/ km')->required(),
                    TextInput::make('min_fee')->numeric()->prefix('$')->required(),
                    TextInput::make('max_fee')->numeric()->prefix('$')->placeholder('No cap'),
                    TextInput::make('zone_surcharge')->numeric()->prefix('$')->default(0),
                    TextInput::make('night_surcharge')->numeric()->prefix('$')->default(0),
                    TimePicker::make('night_starts_at')->seconds(false),
                    TimePicker::make('night_ends_at')->seconds(false),
                    TextInput::make('weather_surcharge')->numeric()->prefix('$')->default(0),
                    Toggle::make('weather_surcharge_active')->label('Bad-weather surcharge ON')->inline(false),
                    TextInput::make('driver_cash_limit')->numeric()->prefix('$')->required()
                        ->helperText('Cash a driver may hold before new cash orders stop.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ColorColumn::make('color'),
                TextColumn::make('name')->searchable(query: Translatable::search('name'))->weight('semibold')->description(fn (Zone $r) => $r->city),
                ToggleColumn::make('is_active')->label('Open'),
                TextColumn::make('fee')->label('Fee formula')->state(fn (Zone $r) => "\${$r->base_fee} + \${$r->per_km_fee}/km (min \${$r->min_fee}".($r->max_fee ? ", max \${$r->max_fee}" : '').')'),
                ToggleColumn::make('weather_surcharge_active')->label('Weather +'),
                TextColumn::make('kitchens_count')->counts('kitchens')->label('Kitchens'),
                TextColumn::make('drivers_count')->counts('drivers')->label('Drivers'),
                TextColumn::make('driver_cash_limit')->label('Cash limit')->money('USD'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListZones::route('/'),
            'create' => CreateZone::route('/create'),
            'edit' => EditZone::route('/{record}/edit'),
        ];
    }
}
