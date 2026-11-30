<?php

namespace App\Filament\Resources\Companies;

use App\Enums\CompanyStatus;
use App\Enums\CompanyType;
use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Companies\Pages\CreateCompany;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\Companies\RelationManagers\BranchesRelationManager;
use App\Filament\Resources\Companies\RelationManagers\InvoicesRelationManager;
use App\Filament\Resources\Companies\RelationManagers\MembersRelationManager;
use App\Filament\Resources\Companies\RelationManagers\OrdersRelationManager;
use App\Models\Company;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Business buyers (supermarkets, restaurants, cloud kitchens): onboarding approval,
 * price list, credit limit and terms, branches, people, invoices and payments.
 */
class CompanyResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'business_accounts';

    protected static ?string $model = Company::class;

    protected static ?string $modelLabel = 'Business account';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Customers;

    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        $pending = Company::where('status', CompanyStatus::Pending)->count();

        return $pending ? (string) $pending : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('Business')->columns(3)->columnSpanFull()->schema([
                TextInput::make('name')->required()->maxLength(150),
                TextInput::make('legal_name')->maxLength(150),
                Select::make('type')->options(CompanyType::class)->required()->default(CompanyType::Restaurant),
                TextInput::make('tax_number')->label('Tax / VAT number')->maxLength(50),
                TextInput::make('email')->email(),
                TextInput::make('phone')->tel(),
                Select::make('status')->options(CompanyStatus::class)->required()->default(CompanyStatus::Pending),
                Textarea::make('notes')->rows(2)->columnSpan(2),
            ]),
            Section::make('Commercial terms')->columns(3)->columnSpanFull()->schema([
                Select::make('price_list_id')->relationship('priceList', 'name')->searchable()->preload()->placeholder('Catalogue prices'),
                TextInput::make('credit_limit')->numeric()->minValue(0)->prefix('$')->default(0)
                    ->helperText('0 = no credit: the business pays for each order.'),
                TextInput::make('payment_terms_days')->label('Payment terms (days)')->numeric()->integer()->minValue(0)->maxValue(180)->default(30),
                Toggle::make('tax_exempt'),
                Placeholder::make('credit_status')->label('Credit now')
                    ->content(fn (?Company $record) => $record
                        ? 'Owed '.money($record->balanceOwed()).' · on open orders '.money($record->pendingCreditOrders()).' · available '.money($record->availableCredit())
                        : '—')
                    ->columnSpan(2),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['priceList', 'receivableWallet'])->withCount('branches'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->weight('bold')->description(fn (Company $r) => $r->legal_name),
                TextColumn::make('type')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('branches_count')->label('Branches'),
                TextColumn::make('priceList.name')->label('Price list')->placeholder('Catalogue'),
                TextColumn::make('credit_limit')->money('USD'),
                TextColumn::make('owed')->label('Owed')->money('USD')->state(fn (Company $r) => $r->balanceOwed())
                    ->color(fn (Company $r) => $r->hasOverdueInvoices() ? 'danger' : null),
                TextColumn::make('available')->label('Available')->money('USD')->state(fn (Company $r) => $r->availableCredit()),
                TextColumn::make('created_at')->date()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(CompanyStatus::class),
                SelectFilter::make('type')->options(CompanyType::class),
            ])
            ->recordActions([
                CompanyActions::approve(),
                EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            BranchesRelationManager::class,
            MembersRelationManager::class,
            InvoicesRelationManager::class,
            OrdersRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompanies::route('/'),
            'create' => CreateCompany::route('/create'),
            'edit' => EditCompany::route('/{record}/edit'),
        ];
    }
}
