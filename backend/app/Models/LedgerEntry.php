<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Immutable ledger line. Positive amount = credit to the wallet. */
class LedgerEntry extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'exchange_rate' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Ledger entries are immutable.'));
        static::deleting(fn () => throw new \LogicException('Ledger entries are immutable.'));
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class, 'ledger_transaction_id');
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }
}
