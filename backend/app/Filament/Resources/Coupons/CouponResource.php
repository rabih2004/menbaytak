<?php

namespace App\Filament\Resources\Coupons;

use App\Enums\CouponType;
use App\Enums\FundedBy;
use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Coupons\Pages\CreateCoupon;
use App\Filament\Resources\Coupons\Pages\EditCoupon;
use App\Filament\Resources\Coupons\Pages\ListCoupons;
use App\Filament\Support\Translatable;
use App\Models\Coupon;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

/** Customer promo codes and plan coupons, with who funds the discount. */
class CouponResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'plans_finance';

    protected static ?string $model = Coupon::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Pricing;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        $type = fn (Get $get) => $get('type') instanceof CouponType ? $get('type') : CouponType::tryFrom((string) $get('type'));

        return $schema->columns(2)->components([
            Section::make('Code')->columns(3)->columnSpanFull()->schema([
                TextInput::make('code')->required()->unique(ignoreRecord: true)->maxLength(40)
                    ->default(fn () => strtoupper(Str::random(8)))
                    ->dehydrateStateUsing(fn (string $state) => strtoupper(trim($state))),
                Select::make('audience')->options(['customer' => 'Customer orders', 'kitchen_plan' => 'Kitchen plans', 'driver_plan' => 'Driver plans'])->default('customer')->required(),
                Select::make('kitchen_id')->relationship('kitchen', 'slug')->searchable()->placeholder('All kitchens'),
                Translatable::make('description', 'Description', required: false),
            ]),
            Section::make('Discount')->columns(4)->columnSpanFull()->schema([
                Select::make('type')->options(CouponType::class)->required()->live(),
                TextInput::make('value')->numeric()->required()
                    ->suffix(fn (Get $get) => $type($get) === CouponType::Percent ? '%' : '$')
                    ->hidden(fn (Get $get) => $type($get) === CouponType::FreeDelivery),
                TextInput::make('max_discount')->numeric()->prefix('$')->placeholder('No cap'),
                TextInput::make('min_order')->numeric()->prefix('$')->default(0),
                Select::make('funded_by')->options(FundedBy::class)->default('platform')->required()->live(),
                TextInput::make('kitchen_share_percent')->numeric()->suffix('%')->default(50)
                    ->visible(fn (Get $get) => ($get('funded_by') instanceof FundedBy ? $get('funded_by')->value : $get('funded_by')) === 'shared'),
            ]),
            Section::make('Limits')->columns(4)->columnSpanFull()->schema([
                TextInput::make('usage_limit')->numeric()->placeholder('Unlimited'),
                TextInput::make('per_user_limit')->numeric()->default(1),
                Toggle::make('first_order_only')->inline(false),
                Toggle::make('is_active')->default(true)->inline(false),
                DateTimePicker::make('starts_at'),
                DateTimePicker::make('ends_at')->after('starts_at'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')->searchable()->fontFamily('mono')->weight('bold')->copyable(),
                TextColumn::make('type')->badge(),
                TextColumn::make('value')->formatStateUsing(fn ($state, Coupon $r) => match ($r->type) {
                    CouponType::Percent => "{$state}%", CouponType::Fixed => '$'.$state, default => '—',
                }),
                TextColumn::make('funded_by')->badge(),
                TextColumn::make('kitchen.name')->label('Kitchen')->placeholder('All'),
                TextColumn::make('used_count')->label('Used')->formatStateUsing(fn ($state, Coupon $r) => $state.($r->usage_limit ? " / {$r->usage_limit}" : '')),
                TextColumn::make('ends_at')->dateTime('d M Y')->placeholder('No end'),
                ToggleColumn::make('is_active'),
            ])
            ->filters([
                SelectFilter::make('type')->options(CouponType::class),
                SelectFilter::make('funded_by')->options(FundedBy::class),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCoupons::route('/'),
            'create' => CreateCoupon::route('/create'),
            'edit' => EditCoupon::route('/{record}/edit'),
        ];
    }
}
