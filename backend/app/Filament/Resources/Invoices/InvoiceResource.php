<?php

namespace App\Filament\Resources\Invoices;

use App\Enums\PaymentMethod;
use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Models\Invoice;
use App\Services\Billing\SubscriptionService;
use App\Services\Business\BusinessBilling;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Subscription invoices (kitchens, drivers) and order invoices (business accounts).
 * Offline payments (cash, OMT, bank, Whish) are recorded here and the receipt is issued.
 */
class InvoiceResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'plans_finance';

    protected static ?string $model = Invoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Finance;

    protected static ?int $navigationSort = 3;

    public static function getNavigationBadge(): ?string
    {
        $open = Invoice::where('status', 'open')->count();

        return $open ? (string) $open : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('billable'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('number')->searchable()->fontFamily('mono')->weight('bold'),
                TextColumn::make('billable_type')->label('Type')->badge(),
                TextColumn::make('billable')->label('Account')
                    ->state(fn (Invoice $r) => in_array($r->billable_type, ['kitchen', 'company'], true) ? $r->billable?->name : $r->billable?->user?->name),
                TextColumn::make('total')->money('USD'),
                TextColumn::make('amount_paid')->label('Paid')->money('USD')->toggleable(),
                TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) {
                    'paid' => 'success', 'open' => 'warning', default => 'gray',
                }),
                TextColumn::make('period')->state(fn (Invoice $r) => $r->period_start ? $r->period_start->format('d M').' – '.$r->period_end?->format('d M Y') : '—'),
                TextColumn::make('due_at')->date(),
                TextColumn::make('paid_at')->dateTime()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->options(['open' => 'Open', 'paid' => 'Paid', 'void' => 'Void']),
                SelectFilter::make('billable_type')->label('Type')->options(['kitchen' => 'Kitchen', 'driver' => 'Driver', 'company' => 'Business account']),
            ])
            ->recordActions([
                Action::make('recordPayment')
                    ->label('Record payment')
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->color('success')
                    ->visible(fn (Invoice $r) => $r->status === 'open')
                    ->schema([
                        // Business invoices can be paid in part
                        TextInput::make('amount')->numeric()->minValue(0.01)->prefix('$')
                            ->default(fn (Invoice $record) => $record->balanceDue())
                            ->visible(fn (Invoice $record) => $record->type === 'order')
                            ->required(fn (Invoice $record) => $record->type === 'order'),
                        Select::make('method')->required()->options([
                            PaymentMethod::Cash->value => 'Cash',
                            PaymentMethod::Omt->value => 'OMT',
                            PaymentMethod::Whish->value => 'Whish',
                            PaymentMethod::BankTransfer->value => 'Bank transfer',
                        ]),
                        TextInput::make('reference')->label('Reference / receipt no.'),
                    ])
                    ->action(function (Invoice $r, array $data, SubscriptionService $service) {
                        $payment = $r->type === 'order'
                            ? app(BusinessBilling::class)->recordPayment($r->billable, (float) $data['amount'], PaymentMethod::from($data['method']), $data['reference'] ?? null, auth()->user(), $r)
                            : $service->recordPayment($r, PaymentMethod::from($data['method']), $data['reference'] ?? null, auth()->user());
                        Notification::make()->title("Payment recorded · receipt {$payment->receipt_number}")->success()->send();
                    }),
                Action::make('void')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('gray')
                    ->visible(fn (Invoice $r) => $r->status === 'open')
                    ->requiresConfirmation()
                    ->action(fn (Invoice $r) => $r->update(['status' => 'void'])),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListInvoices::route('/')];
    }
}
