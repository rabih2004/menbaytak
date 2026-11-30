<?php

namespace App\Services\Billing;

use App\Enums\KitchenStatus;
use App\Enums\PayoutStatus;
use App\Enums\WalletType;
use App\Models\Kitchen;
use App\Models\Payout;
use App\Models\User;
use App\Services\Ledger\Ledger;
use App\Services\Ledger\LedgerLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Weekly payouts to kitchens by Whish or bank transfer, with a statement per period. */
class PayoutService
{
    public function __construct(protected Ledger $ledger) {}

    /** Creates a pending payout for every kitchen whose earnings balance is above the minimum. */
    public function generateWeekly(string $method = 'whish'): int
    {
        $minimum = (float) platform('payouts.minimum_amount');
        $periodEnd = now()->subDay()->endOfDay();
        $periodStart = $periodEnd->copy()->subDays(6)->startOfDay();
        $created = 0;

        Kitchen::where('status', KitchenStatus::Approved)->each(function (Kitchen $kitchen) use ($minimum, $method, $periodStart, $periodEnd, &$created) {
            $wallet = $this->ledger->wallet($kitchen, WalletType::KitchenEarnings);
            $pending = (float) $kitchen->payouts()->whereIn('status', [PayoutStatus::Pending, PayoutStatus::Processing])->sum('amount');
            $available = round((float) $wallet->balance - $pending, 2);

            if ($available < $minimum) {
                return;
            }

            $kitchen->payouts()->create([
                'number' => 'PO-'.now()->format('ymd').'-'.str_pad((string) $kitchen->id, 5, '0', STR_PAD_LEFT),
                'wallet_id' => $wallet->id,
                'amount' => $available,
                'method' => $method,
                'status' => PayoutStatus::Pending,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'destination' => ['whatsapp' => $kitchen->whatsapp, 'phone' => $kitchen->phone],
            ]);

            $created++;
        });

        return $created;
    }

    public function markPaid(Payout $payout, ?string $reference, ?User $by): Payout
    {
        if ($payout->status === PayoutStatus::Paid) {
            throw ValidationException::withMessages(['payout' => 'Already paid.']);
        }

        return DB::transaction(function () use ($payout, $reference, $by) {
            $this->ledger->post('payout', $payout, [
                LedgerLine::make($payout->wallet, -(float) $payout->amount, "Payout {$payout->number}"),
                LedgerLine::make($this->ledger->platform(WalletType::PlatformClearing), (float) $payout->amount, "Paid out via {$payout->method}"),
            ], "Payout {$payout->number}");

            $payout->update([
                'status' => PayoutStatus::Paid,
                'reference' => $reference,
                'processed_by_id' => $by?->id,
                'paid_at' => now(),
            ]);

            return $payout;
        });
    }
}
