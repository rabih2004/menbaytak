<?php

namespace App\Filament\Resources\Users;

use App\Enums\UserStatus;
use App\Enums\WalletType;
use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Models\User;
use App\Services\Ledger\Ledger;
use App\Services\Ledger\LedgerLine;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Customers: profiles, order history, wallet, blocks. */
class UserResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'customers';

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Customers;

    protected static ?string $modelLabel = 'Customer';

    protected static ?string $slug = 'customers';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('is_staff', false)->withCount('orders');
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'phone', 'email'];
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Profile')->columnSpan(1)->schema([
                TextEntry::make('name'),
                TextEntry::make('phone')->copyable(),
                TextEntry::make('email')->placeholder('—'),
                TextEntry::make('status')->badge(),
                TextEntry::make('status_reason')->placeholder('—'),
                TextEntry::make('locale')->badge()->color('gray'),
                TextEntry::make('cash_orders_count')->label('Cash orders'),
                TextEntry::make('referral_code')->fontFamily('mono'),
                TextEntry::make('wallet')->label('Wallet balance')->state(fn (User $r) => app(Ledger::class)->wallet($r, WalletType::CustomerCredit)->balance)->money('USD'),
                TextEntry::make('created_at')->label('Joined')->dateTime(),
            ]),
            Section::make('Recent orders')->columnSpan(2)->schema([
                RepeatableEntry::make('orders')
                    ->hiddenLabel()
                    ->state(fn (User $r) => $r->orders()->with('kitchen')->latest()->limit(15)->get())
                    ->table([
                        TableColumn::make('Order'),
                        TableColumn::make('Kitchen'),
                        TableColumn::make('Status'),
                        TableColumn::make('Total'),
                        TableColumn::make('Date'),
                    ])
                    ->schema([
                        TextEntry::make('number')->fontFamily('mono')->url(fn ($record) => route('filament.admin.resources.orders.view', $record)),
                        TextEntry::make('kitchen.name'),
                        TextEntry::make('status')->badge(),
                        TextEntry::make('total')->money('USD'),
                        TextEntry::make('created_at')->dateTime('d M Y'),
                    ]),
                Section::make('Addresses')->schema([
                    RepeatableEntry::make('addresses')->hiddenLabel()->schema([
                        TextEntry::make('label')->badge(),
                        TextEntry::make('area'),
                        TextEntry::make('landmark')->placeholder('—'),
                    ])->columns(3),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->weight('semibold')->placeholder('(no name yet)'),
                TextColumn::make('phone')->searchable()->copyable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('orders_count')->label('Orders')->sortable(),
                TextColumn::make('locale')->badge()->color('gray'),
                TextColumn::make('last_seen_at')->since()->placeholder('—'),
                TextColumn::make('created_at')->label('Joined')->date()->sortable(),
            ])
            ->filters([SelectFilter::make('status')->options(UserStatus::class)])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make(static::accountActions()),
            ]);
    }

    /** @return list<Action> */
    public static function accountActions(): array
    {
        return [
            Action::make('block')
                ->icon(Heroicon::OutlinedNoSymbol)
                ->color('danger')
                ->visible(fn (User $r) => $r->status === UserStatus::Active)
                ->schema([Textarea::make('reason')->required()])
                ->action(function (User $r, array $data) {
                    $r->forceFill(['status' => UserStatus::Blocked, 'status_reason' => $data['reason']])->save();
                    $r->tokens()->delete();
                }),
            Action::make('unblock')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible(fn (User $r) => $r->status !== UserStatus::Active)
                ->requiresConfirmation()
                ->action(fn (User $r) => $r->forceFill(['status' => UserStatus::Active, 'status_reason' => null])->save()),
            Action::make('credit')
                ->label('Add wallet credit')
                ->icon(Heroicon::OutlinedGift)
                ->color('primary')
                ->schema([
                    TextInput::make('amount')->numeric()->prefix('$')->required()->minValue(0.5)->maxValue(100),
                    TextInput::make('reason')->required(),
                ])
                ->action(function (User $r, array $data, Ledger $ledger) {
                    $ledger->post('adjustment', $r, [
                        LedgerLine::make($ledger->platform(WalletType::PlatformPromotions), -(float) $data['amount'], $data['reason']),
                        LedgerLine::make($ledger->wallet($r, WalletType::CustomerCredit), (float) $data['amount'], $data['reason']),
                    ], "Promo credit: {$data['reason']}");

                    Notification::make()->title('Credit added')->success()->send();
                }),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'view' => ViewUser::route('/{record}'),
        ];
    }
}
