<?php

namespace App\Models\Concerns;

use App\Models\Badge;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

trait HasBadges
{
    public function badges(): MorphToMany
    {
        return $this->morphToMany(Badge::class, 'badgeable')
            ->withPivot(['granted_by_id', 'expires_at'])
            ->withTimestamps();
    }

    public function grantBadge(string $slug, ?int $grantedById = null): void
    {
        $badge = Badge::where('slug', $slug)->firstOrFail();

        $this->badges()->syncWithoutDetaching([$badge->id => ['granted_by_id' => $grantedById]]);
    }

    public function revokeBadge(string $slug): void
    {
        $this->badges()->detach(Badge::where('slug', $slug)->value('id'));
    }

    public function hasBadge(string $slug): bool
    {
        return $this->badges->contains('slug', $slug);
    }
}
