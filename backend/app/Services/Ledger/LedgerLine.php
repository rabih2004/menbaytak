<?php

namespace App\Services\Ledger;

use App\Models\Wallet;

/** One line of a ledger transaction, held in integer cents to avoid float drift. */
final class LedgerLine
{
    public readonly int $cents;

    public function __construct(
        public readonly Wallet $wallet,
        float $amount,
        public readonly ?string $memo = null,
    ) {
        $this->cents = (int) round($amount * 100);
    }

    public static function make(Wallet $wallet, float $amount, ?string $memo = null): self
    {
        return new self($wallet, $amount, $memo);
    }

    public function amount(): float
    {
        return $this->cents / 100;
    }
}
