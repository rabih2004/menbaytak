<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Spatie\Translatable\HasTranslations;

class Badge extends Model
{
    use HasTranslations;

    public const VERIFIED = 'verified';

    public const KITCHEN_INSPECTED = 'kitchen_inspected';

    public const BACKGROUND_CHECKED = 'background_checked';

    public const TOP_RATED = 'top_rated';

    public const FAST_PREPARER = 'fast_preparer';

    protected $guarded = ['id'];

    public array $translatable = ['name', 'description'];

    protected function casts(): array
    {
        return ['is_automatic' => 'boolean'];
    }

    public function kitchens(): MorphToMany
    {
        return $this->morphedByMany(Kitchen::class, 'badgeable')->withTimestamps();
    }

    public function drivers(): MorphToMany
    {
        return $this->morphedByMany(Driver::class, 'badgeable')->withTimestamps();
    }
}
