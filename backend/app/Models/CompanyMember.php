<?php

namespace App\Models;

use App\Enums\CompanyRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyMember extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['role' => 'buyer'];

    protected function casts(): array
    {
        return ['role' => CompanyRole::class];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(CompanyBranch::class);
    }

    public function canUseBranch(CompanyBranch $branch): bool
    {
        return $branch->company_id === $this->company_id
            && ($this->branch_id === null || $this->branch_id === $branch->id);
    }
}
