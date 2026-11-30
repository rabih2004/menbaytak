<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Spatie\Translatable\HasTranslations;

class Page extends Model
{
    use HasTranslations;

    protected $guarded = ['id'];

    public array $translatable = ['title', 'body'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean'];
    }

    /** The published slugs are part of /meta (footer links), so refresh it when pages change. */
    protected static function booted(): void
    {
        static::saved(fn () => collect(config('menbaytak.locales'))->each(fn ($l) => Cache::forget("meta:{$l}")));
        static::deleted(fn () => collect(config('menbaytak.locales'))->each(fn ($l) => Cache::forget("meta:{$l}")));
    }
}
