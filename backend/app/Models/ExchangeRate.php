<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class ExchangeRate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:4',
            'effective_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (self $rate) => Cache::forget("exchange_rate:{$rate->base}:{$rate->quote}"));
    }

    public function setBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by_id');
    }

    /** Current rate set by admin (USD → LBP by default). */
    public static function current(string $base = 'USD', string $quote = 'LBP'): ?float
    {
        return Cache::remember("exchange_rate:{$base}:{$quote}", 600, function () use ($base, $quote) {
            $rate = static::where('base', $base)->where('quote', $quote)
                ->where('effective_at', '<=', now())
                ->latest('effective_at')
                ->value('rate');

            return $rate !== null ? (float) $rate : null;
        });
    }
}
