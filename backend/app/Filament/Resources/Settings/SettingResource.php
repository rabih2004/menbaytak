<?php

namespace App\Filament\Resources\Settings;

use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Settings\Pages\ManageSettings;
use App\Models\Setting;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Arr;
use UnitEnum;

/**
 * Overrides for business rules in config/menbaytak.php (timeouts, thresholds, cash limits).
 * Key format: "<group>.<key>", e.g. dispatch.offer_timeout_seconds.
 */
class SettingResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'settings';

    protected static ?string $model = Setting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Settings;

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'Platform rule';

    public static function form(Schema $schema): Schema
    {
        $known = collect(Arr::dot(config('menbaytak')))
            ->filter(fn ($v, $k) => is_scalar($v) && preg_match('/^(orders|dispatch|drivers|reviews|kyc|subscriptions|payouts|tax|business)\./', $k))
            ->mapWithKeys(fn ($v, $k) => [$k => "{$k}  (default: {$v})"]);

        return $schema->components([
            Select::make('full_key')
                ->label('Rule')
                ->options($known)
                ->searchable()
                ->required()
                ->formatStateUsing(fn (?Setting $record) => $record ? "{$record->group}.{$record->key}" : null)
                ->disabledOn('edit')
                ->dehydrated(fn (string $operation) => $operation === 'create'),
            TextInput::make('value')->required()->helperText('Numbers, true/false or text.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('group')->badge(),
                TextColumn::make('key')->fontFamily('mono')->searchable(),
                TextColumn::make('value')->formatStateUsing(fn ($state) => is_bool($state) ? ($state ? 'true' : 'false') : (string) $state)->weight('bold'),
                TextColumn::make('default')->state(fn (Setting $r) => (string) config("menbaytak.{$r->group}.{$r->key}"))->color('gray'),
                TextColumn::make('updated_at')->since(),
            ])
            ->recordActions([
                EditAction::make()->mutateDataUsing(fn (array $data) => ['value' => static::castValue($data['value'])]),
                DeleteAction::make()->label('Reset to default'),
            ]);
    }

    /** Cast "30" → 30, "true" → true, so rules keep their types. */
    public static function castValue(mixed $value): mixed
    {
        return match (true) {
            is_numeric($value) => $value + 0,
            in_array(strtolower((string) $value), ['true', 'false'], true) => strtolower($value) === 'true',
            default => $value,
        };
    }

    public static function getPages(): array
    {
        return ['index' => ManageSettings::route('/')];
    }
}
