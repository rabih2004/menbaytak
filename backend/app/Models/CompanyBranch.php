<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A delivery location of a business (store, restaurant, kitchen). */
class CompanyBranch extends Model
{
    use Audited;

    protected $guarded = ['id'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return [
            'lat' => 'float',
            'lng' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'branch_id');
    }

    /** Same shape as Address::snapshot() so every front end renders it unchanged. */
    public function snapshot(): array
    {
        return [
            'label' => $this->name,
            'lat' => $this->lat,
            'lng' => $this->lng,
            'area' => $this->area,
            'street' => $this->street,
            'building' => $this->building,
            'floor' => $this->floor,
            'apartment' => null,
            'landmark' => $this->directions,
            'voice_note' => null,
            'contact_phone' => $this->contact_phone,
            'contact_name' => $this->contact_name,
            'company' => $this->company?->name,
        ];
    }
}
