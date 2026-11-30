<?php

namespace App\Filament\Resources\Payouts;

use App\Enums\PayoutStatus;
use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Payouts\Pages\ListPayouts;
use App\Models\Payout;
use App\Services\Billing\PayoutService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class PayoutResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'payouts';

    protected static ?string $model = Payout::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Finance;

    protected static ?int $navigationSort = 4;

    public static function getNavigationBadge(): ?string
    {
        $n = Payout::where('status', PayoutStatus::Pending)->count();

        return $n ? (string) $n : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('payee'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('number')->fontFamily('mono')->weight('bold')->searchable(),
                TextColumn::make('payee')->label('Kitchen / driver')
                    ->state(fn (Payout $r) => $r->payee_type === 'kitchen' ? $r->payee?->name : $r->payee?->user?->name)
                    ->description(fn (Payout $r) => $r->destination['whatsapp'] ?? $r->destination['phone'] ?? null),
                TextColumn::make('amount')->money('USD')->weight('bold'),
                TextColumn::make('method')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('period')->state(fn (Payout $r) => $r->period_start?->format('d M').' – '.$r->period_end?->format('d M Y')),
                TextColumn::make('reference')->placeholder('—'),
                TextColumn::make('paid_at')->dateTime()->placeholder('—'),
            ])
            ->filters([SelectFilter::make('status')->options(PayoutStatus::class)])
            ->headerActions([
                Action::make('generate')
                    ->label('Generate weekly payouts')
                    ->icon(Heroicon::OutlinedSparkles)
                    ->requiresConfirmation()
                    ->modalDescription('Creates a pending payout for each kitchen whose unpaid earnings are above the minimum.')
                    ->action(function (PayoutService $service) {
                        $n = $service->generateWeekly();
                        Notification::make()->title("{$n} payouts created")->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('markPaid')
                    ->label('Mark paid')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(fn (Payout $r) => in_array($r->status, [PayoutStatus::Pending, PayoutStatus::Processing], true))
                    ->schema([TextInput::make('reference')->label('Whish / bank reference')->required()])
                    ->action(function (Payout $r, array $data, PayoutService $service) {
                        $service->markPaid($r, $data['reference'], auth()->user());
                        Notification::make()->title('Payout marked paid')->success()->send();
                    }),
                Action::make('cancel')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('gray')
                    ->visible(fn (Payout $r) => $r->status === PayoutStatus::Pending)
                    ->requiresConfirmation()
                    ->action(fn (Payout $r) => $r->update(['status' => PayoutStatus::Cancelled])),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListPayouts::route('/')];
    }
}
