<?php

namespace App\Filament\Resources\Companies;

use App\Enums\CompanyStatus;
use App\Enums\PaymentMethod;
use App\Models\Company;
use App\Services\Business\BusinessBilling;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

/** Onboarding, suspension, payments on account and statements for business accounts. */
class CompanyActions
{
    public static function approve(): Action
    {
        return Action::make('approve')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->visible(fn (Company $record) => $record->status !== CompanyStatus::Active)
            ->schema([
                TextInput::make('credit_limit')->numeric()->minValue(0)->prefix('$')
                    ->default(fn (Company $record) => (float) $record->credit_limit)
                    ->helperText('0 = pay per order.'),
                TextInput::make('payment_terms_days')->label('Payment terms (days)')->numeric()->integer()->minValue(0)
                    ->default(fn (Company $record) => $record->payment_terms_days),
            ])
            ->action(function (Company $record, array $data) {
                $record->update($data + [
                    'status' => CompanyStatus::Active,
                    'approved_by_id' => auth()->id(),
                    'approved_at' => now(),
                ]);
                Notification::make()->title("{$record->name} is active")->success()->send();
            });
    }

    public static function suspend(): Action
    {
        return Action::make('suspend')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->visible(fn (Company $record) => $record->status === CompanyStatus::Active)
            ->requiresConfirmation()
            ->modalDescription('People in this account can no longer place orders. Open invoices stay payable.')
            ->action(fn (Company $record) => $record->update(['status' => CompanyStatus::Suspended]));
    }

    /** Money received from the business; allocated to the oldest open invoices unless one is picked. */
    public static function recordPayment(): Action
    {
        return Action::make('recordPayment')
            ->label('Record payment')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('success')
            ->schema([
                TextInput::make('amount')->numeric()->minValue(0.01)->prefix('$')->required()
                    ->default(fn (Company $record) => $record->balanceOwed() ?: null),
                Select::make('method')->required()->options([
                    PaymentMethod::BankTransfer->value => 'Bank transfer',
                    PaymentMethod::Cash->value => 'Cash',
                    PaymentMethod::Omt->value => 'OMT',
                    PaymentMethod::Whish->value => 'Whish',
                ])->default(PaymentMethod::BankTransfer->value),
                Select::make('invoice_id')->label('Apply to invoice first')
                    ->options(fn (Company $record) => $record->invoices()->where('type', 'order')->where('status', 'open')->orderBy('due_at')->get()
                        ->mapWithKeys(fn ($i) => [$i->id => "{$i->number} · due {$i->due_at?->format('d M')} · ".money($i->balanceDue())]))
                    ->placeholder('Oldest first'),
                TextInput::make('reference')->label('Reference / receipt no.'),
            ])
            ->action(function (Company $record, array $data, BusinessBilling $billing) {
                $invoice = ! empty($data['invoice_id']) ? $record->invoices()->find($data['invoice_id']) : null;
                $payment = $billing->recordPayment($record, (float) $data['amount'], PaymentMethod::from($data['method']), $data['reference'] ?? null, auth()->user(), $invoice);

                Notification::make()->title('Payment recorded · receipt '.$payment->receipt_number)->success()->send();
            });
    }

    /** Account statement for the last 90 days (any period is available to the business in the API). */
    public static function statement(): Action
    {
        return Action::make('statement')
            ->icon(Heroicon::OutlinedDocumentChartBar)
            ->color('gray')
            ->modalHeading(fn (Company $record) => "Statement · {$record->name} · last 90 days")
            ->modalContent(fn (Company $record) => new HtmlString(self::statementHtml(
                app(BusinessBilling::class)->statement($record, now()->subDays(90), now())
            )))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close');
    }

    protected static function statementHtml(array $s): string
    {
        $e = fn ($v) => e((string) $v);
        $rows = collect($s['entries'])->map(fn ($r) => '<tr><td>'.$e(substr($r['date'], 0, 10)).'</td><td>'.$e($r['description']).'</td>'
            .'<td style="text-align:right">'.($r['debit'] ? money($r['debit']) : '').'</td>'
            .'<td style="text-align:right">'.($r['credit'] ? money($r['credit']) : '').'</td>'
            .'<td style="text-align:right">'.money($r['balance']).'</td></tr>')->implode('');

        $open = collect($s['open_invoices'])->map(fn ($i) => $e($i['number']).' · due '.$e($i['due_at']).' · '.money($i['balance_due']).($i['overdue'] ? ' <b style="color:#dc2626">overdue</b>' : ''))->implode('<br>');

        return '<table style="width:100%;font-size:13px;border-collapse:collapse" cellpadding="4"><thead><tr style="text-align:left"><th>Date</th><th>Description</th><th style="text-align:right">Charged</th><th style="text-align:right">Paid</th><th style="text-align:right">Balance</th></tr></thead><tbody>'
            .'<tr><td colspan="4">Opening balance</td><td style="text-align:right">'.money($s['opening_balance']).'</td></tr>'
            .$rows
            .'<tr><td colspan="4"><b>Closing balance</b></td><td style="text-align:right"><b>'.money($s['closing_balance']).'</b></td></tr>'
            .'</tbody></table>'
            .($open ? '<p style="margin-top:12px;font-size:13px"><b>Open invoices</b><br>'.$open.'</p>' : '');
    }
}
