<?php

namespace App\Filament\Resources\Drivers;

use App\Enums\DocumentStatus;
use App\Enums\DriverStatus;
use App\Enums\KycStatus;
use App\Enums\WalletType;
use App\Models\Badge;
use App\Models\Driver;
use App\Services\Ledger\Ledger;
use App\Services\Ledger\LedgerLine;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

final class DriverActions
{
    protected static function isReviewer(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(['super_admin', 'kyc_reviewer']);
    }

    /** No driver receives an order until phone, ID, live selfie and this review all pass. */
    public static function approve(): Action
    {
        return Action::make('approveDriver')
            ->label('Approve driver')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->visible(fn (Driver $r) => self::isReviewer() && in_array($r->status, [DriverStatus::PendingReview, DriverStatus::Rejected], true))
            ->requiresConfirmation()
            ->modalDescription('Confirm the ID photo matches the live selfie and the documents are valid.')
            ->action(function (Driver $r) {
                $r->documents()->where('status', DocumentStatus::Pending)->update([
                    'status' => DocumentStatus::Approved, 'reviewed_by_id' => auth()->id(), 'reviewed_at' => now(),
                ]);

                $r->update([
                    'status' => DriverStatus::Approved,
                    'kyc_status' => KycStatus::Passed,
                    'approved_at' => now(),
                    'approved_by_id' => auth()->id(),
                    'status_reason' => null,
                    'last_selfie_check_at' => now(),
                ]);

                $r->kycChecks()->latest()->first()?->update(['status' => KycStatus::Passed, 'completed_at' => now()]);

                if ($r->documents()->where('type', 'criminal_record')->where('status', DocumentStatus::Approved)->exists()) {
                    $r->update(['background_checked' => true]);
                    $r->grantBadge(Badge::BACKGROUND_CHECKED, auth()->id());
                }

                Notification::make()->title('Driver approved')->success()->send();
            });
    }

    public static function reject(): Action
    {
        return Action::make('rejectDriver')
            ->label('Reject')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (Driver $r) => self::isReviewer() && $r->status === DriverStatus::PendingReview)
            ->schema([Textarea::make('reason')->label('Reason shown to the driver')->required()])
            ->action(function (Driver $r, array $data) {
                $r->update(['status' => DriverStatus::Rejected, 'kyc_status' => KycStatus::Failed, 'status_reason' => $data['reason']]);
                $r->kycChecks()->latest()->first()?->update(['status' => KycStatus::Failed, 'completed_at' => now()]);
            });
    }

    public static function suspend(): Action
    {
        return Action::make('suspendDriver')
            ->label('Suspend')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->visible(fn (Driver $r) => $r->status === DriverStatus::Approved)
            ->schema([Textarea::make('reason')->required()])
            ->action(fn (Driver $r, array $data) => $r->update([
                'status' => DriverStatus::Suspended, 'is_online' => false, 'status_reason' => $data['reason'],
            ]));
    }

    public static function reinstate(): Action
    {
        return Action::make('reinstateDriver')
            ->label('Reinstate')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('success')
            ->visible(fn (Driver $r) => $r->status === DriverStatus::Suspended)
            ->requiresConfirmation()
            ->action(fn (Driver $r) => $r->update(['status' => DriverStatus::Approved, 'status_reason' => null]));
    }

    /** Driver pays in the cash collected from customers (Whish, OMT or at the office). */
    public static function settleCash(): Action
    {
        return Action::make('settleCash')
            ->label('Record cash settlement')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('warning')
            ->visible(fn (Driver $r) => (float) $r->cash_in_hand > 0 && (auth()->user()->can('payouts') || auth()->user()->hasRole('super_admin')))
            ->schema(fn (Driver $r) => [
                TextInput::make('amount')->numeric()->prefix('$')->required()->minValue(0.01)->maxValue((float) $r->cash_in_hand)->default((float) $r->cash_in_hand),
                Select::make('method')->options(['whish' => 'Whish', 'omt' => 'OMT', 'office' => 'Cash at office'])->required(),
                TextInput::make('reference')->label('Transfer reference'),
            ])
            ->action(function (Driver $r, array $data, Ledger $ledger) {
                $ledger->post('cash_settlement', $r, [
                    LedgerLine::make($ledger->wallet($r, WalletType::DriverCash), (float) $data['amount'], "Settled via {$data['method']} {$data['reference']}"),
                    LedgerLine::make($ledger->platform(WalletType::PlatformClearing), -(float) $data['amount'], "Cash received from driver #{$r->id}"),
                ], "Cash settlement · {$data['method']}");

                Notification::make()->title('Settlement recorded')->body('Cash balance: $'.number_format((float) $r->fresh()->cash_in_hand, 2))->success()->send();
            });
    }
}
