<?php

namespace App\Filament\Resources\Plans;

use App\Enums\PlanAudience;
use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Plans\Pages\CreatePlan;
use App\Filament\Resources\Plans\Pages\EditPlan;
use App\Filament\Resources\Plans\Pages\ListPlans;
use App\Filament\Support\Translatable;
use App\Models\Plan;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Kitchen tiers (Starter / Pro / Premium) and the driver plan. Prices are set during the pilot. */
class PlanResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'plans_finance';

    protected static ?string $model = Plan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Finance;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        $kitchen = fn (Get $get) => ($get('audience') instanceof PlanAudience ? $get('audience')->value : $get('audience')) === 'kitchen';

        return $schema->columns(2)->components([
            Section::make('Plan')->columnSpanFull()->columns(3)->schema([
                Select::make('audience')->options(PlanAudience::class)->required()->live()->disabledOn('edit'),
                TextInput::make('slug')->required()->unique(ignoreRecord: true)->alphaDash()->disabledOn('edit'),
                TextInput::make('sort')->numeric()->default(0),
                Translatable::make('name', 'Name'),
                Translatable::make('description', 'Description', required: false),
            ]),
            Section::make('Billing')->columnSpanFull()->columns(4)->schema([
                TextInput::make('price')->numeric()->prefix('$')->required(),
                Select::make('interval')->options(['week' => 'Weekly', 'month' => 'Monthly', 'year' => 'Yearly'])->default('month')->required(),
                TextInput::make('trial_days')->numeric()->default(0)->suffix('days'),
                TextInput::make('grace_days')->numeric()->default(5)->suffix('days'),
                TextInput::make('commission_rate')->numeric()->suffix('%')->default(0)
                    ->helperText('Applies only when the "commission" switch is on.'),
                Toggle::make('is_active')->default(true)->inline(false),
                Toggle::make('is_public')->label('Shown to new sign-ups')->default(true)->inline(false),
            ]),
            Section::make('What the plan includes')->columnSpanFull()->columns(3)->visible($kitchen)->schema([
                TextInput::make('features.max_dishes')->label('Max dishes')->numeric()->placeholder('Unlimited'),
                TextInput::make('features.helper_accounts')->label('Helper accounts')->numeric()->default(0),
                Toggle::make('features.promotions')->label('Promotions & discounts'),
                Toggle::make('features.coupons')->label('Coupon codes'),
                Toggle::make('features.scheduled_orders')->label('Scheduled orders'),
                Toggle::make('features.full_reports')->label('Full reports'),
                Toggle::make('features.catering')->label('Catering & events'),
                Toggle::make('features.featured_placement')->label('Featured placement'),
                Toggle::make('features.advanced_analytics')->label('Advanced analytics'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->weight('semibold')->description(fn (Plan $r) => $r->description),
                TextColumn::make('audience')->badge(),
                TextColumn::make('price')->money('USD')->suffix(fn (Plan $r) => " / {$r->interval}"),
                TextColumn::make('trial_days')->suffix(' days trial'),
                TextColumn::make('subscriptions_count')->counts('subscriptions')->label('Subscribers'),
                IconColumn::make('is_active')->boolean(),
                IconColumn::make('is_public')->boolean(),
            ])
            ->filters([SelectFilter::make('audience')->options(PlanAudience::class)])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPlans::route('/'),
            'create' => CreatePlan::route('/create'),
            'edit' => EditPlan::route('/{record}/edit'),
        ];
    }
}
