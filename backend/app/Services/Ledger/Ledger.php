<?php

namespace App\Services\Ledger;

use App\Enums\WalletType;
use App\Models\Driver;
use App\Models\LedgerTransaction;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Double-entry ledger. Every money movement is one transaction whose lines sum to zero.
 * Sign convention: a positive wallet balance is money the platform owes the owner;
 * a negative driver_cash balance is cash the driver holds on the platform's behalf.
 */
class Ledger
{
    public function wallet(?Model $owner, WalletType $type, string $currency = 'USD'): Wallet
    {
        return Wallet::firstOrCreate([
            'owner_type' => $owner?->getMorphClass(),
            'owner_id' => $owner?->getKey(),
            'type' => $type,
            'currency' => $currency,
        ]);
    }

    public function platform(WalletType $type, string $currency = 'USD'): Wallet
    {
        return $this->wallet(null, $type, $currency);
    }

    /**
     * @param  list<LedgerLine>  $lines
     */
    public function post(string $type, ?Model $reference, array $lines, ?string $description = null, ?float $rate = null): LedgerTransaction
    {
        $lines = array_values(array_filter($lines, fn (LedgerLine $l) => $l->cents !== 0));

        if (array_sum(array_map(fn (LedgerLine $l) => $l->cents, $lines)) !== 0) {
            throw new LogicException("Unbalanced ledger transaction [{$type}].");
        }

        return DB::transaction(function () use ($type, $reference, $lines, $description, $rate) {
            $transaction = LedgerTransaction::create([
                'uuid' => (string) Str::uuid(),
                'type' => $type,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'description' => $description,
                'created_by_id' => auth()->id(),
            ]);

            // Lock in a stable order to avoid deadlocks between concurrent postings
            $walletIds = collect($lines)->map(fn (LedgerLine $l) => $l->wallet->id)->unique()->sort()->values();
            $wallets = Wallet::whereIn('id', $walletIds)->lockForUpdate()->get()->keyBy('id');

            foreach ($lines as $line) {
                $wallet = $wallets[$line->wallet->id];
                $newBalance = round((float) $wallet->balance + $line->amount(), 2);
                $wallet->balance = $newBalance;

                $transaction->entries()->create([
                    'wallet_id' => $wallet->id,
                    'amount' => $line->amount(),
                    'currency' => $wallet->currency,
                    'exchange_rate' => $rate,
                    'balance_after' => $newBalance,
                    'memo' => $line->memo,
                ]);
            }

            $wallets->each->save();
            $this->syncDriverCash($wallets);

            return $transaction;
        });
    }

    /** Keep drivers.cash_in_hand in step with their driver_cash wallet. */
    protected function syncDriverCash($wallets): void
    {
        $wallets->filter(fn (Wallet $w) => $w->type === WalletType::DriverCash && $w->owner_type === 'driver')
            ->each(fn (Wallet $w) => Driver::whereKey($w->owner_id)->update(['cash_in_hand' => max(0, -(float) $w->balance)]));
    }
}
