<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Admin-editable platform settings (timeouts, thresholds, toggles).
 * Read with Setting::value('dispatch.offer_timeout_seconds', 30).
 */
class Setting extends Model
{
    use Audited;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('settings:all'));
        static::deleted(fn () => Cache::forget('settings:all'));
    }

    /** @return array<string, mixed> "group.key" => value */
    public static function map(): array
    {
        return Cache::rememberForever('settings:all', fn () => static::query()
            ->get()
            ->mapWithKeys(fn (self $s) => ["{$s->group}.{$s->key}" => $s->value])
            ->all());
    }

    public static function value(string $key, mixed $default = null): mixed
    {
        return static::map()[$key] ?? $default;
    }

    public static function put(string $key, mixed $value, string $type = 'string'): void
    {
        [$group, $name] = str_contains($key, '.') ? explode('.', $key, 2) : ['general', $key];

        static::updateOrCreate(['group' => $group, 'key' => $name], ['value' => $value, 'type' => $type]);
    }
}
