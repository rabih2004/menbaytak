<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Switches for features that exist in the data model but are off at launch
 * (commission, featured listings, customer membership, catering...).
 */
class FeatureFlag extends Model
{
    use Audited;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'rules' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('feature_flags'));
    }

    public static function enabled(string $key): bool
    {
        $flags = Cache::rememberForever('feature_flags', fn () => static::pluck('enabled', 'key')->all());

        return (bool) ($flags[$key] ?? false);
    }
}
