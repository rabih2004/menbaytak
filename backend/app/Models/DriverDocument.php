<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Models\Concerns\PrivateDocument;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverDocument extends Model
{
    use PrivateDocument;

    public const TYPES = [
        'national_id_front', 'national_id_back', 'passport', 'selfie',
        'driving_licence', 'vehicle_photo', 'criminal_record',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => DocumentStatus::class,
            'extracted' => 'array',
            'reviewed_at' => 'datetime',
            'expires_at' => 'date',
        ];
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }
}
