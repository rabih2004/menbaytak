<?php

namespace App\Models;

use App\Enums\CompanyStatus;
use App\Enums\CompanyType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\WalletType;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A business buyer (supermarket, restaurant, cloud kitchen). Its people order for its branches,
 * at its price list, and may buy on credit up to its limit; delivered credit orders are invoiced
 * and tracked on the company_receivable wallet (negative balance = the business owes us).
 */
class Company extends Model
{
    use Audited, SoftDeletes;

    protected $guarded = ['id'];

    protected $attributes = [
        'status' => 'pending',
        'type' => 'restaurant',
        'credit_limit' => 0,
        'payment_terms_days' => 30,
        'tax_exempt' => false,
    ];

    protected function casts(): array
    {
        return [
            'status' => CompanyStatus::class,
            'type' => CompanyType::class,
            'credit_limit' => 'decimal:2',
            'payment_terms_days' => 'integer',
            'tax_exempt' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    // ---- Relations ------------------------------------------------------

    public function branches(): HasMany
    {
        return $this->hasMany(CompanyBranch::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyMember::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_members')->withPivot(['role', 'branch_id'])->withTimestamps();
    }

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function invoices(): MorphMany
    {
        return $this->morphMany(Invoice::class, 'billable');
    }

    public function receivableWallet(): MorphOne
    {
        return $this->morphOne(Wallet::class, 'owner')->where('type', WalletType::CompanyReceivable->value);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    // ---- Credit ---------------------------------------------------------

    public function isActive(): bool
    {
        return $this->status === CompanyStatus::Active;
    }

    public function allowsCredit(): bool
    {
        return $this->isActive() && (float) $this->credit_limit > 0;
    }

    /** Delivered and invoiced, not yet paid. */
    public function balanceOwed(): float
    {
        return round(max(0, -(float) ($this->receivableWallet?->balance ?? 0)), 2);
    }

    /** Credit orders placed but not delivered yet: they will be owed, so they use up credit now. */
    public function pendingCreditOrders(): float
    {
        return round((float) $this->orders()
            ->where('payment_method', PaymentMethod::Credit)
            ->whereIn('status', [OrderStatus::Scheduled, ...OrderStatus::active()])
            ->sum('total'), 2);
    }

    public function availableCredit(): float
    {
        if (! $this->allowsCredit()) {
            return 0.0;
        }

        return round(max(0, (float) $this->credit_limit - $this->balanceOwed() - $this->pendingCreditOrders()), 2);
    }

    public function hasOverdueInvoices(): bool
    {
        return $this->invoices()->where('type', 'order')->where('status', 'open')->where('due_at', '<', now())->exists();
    }
}
