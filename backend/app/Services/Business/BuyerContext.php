<?php

namespace App\Services\Business;

use App\Models\Company;
use App\Models\CompanyBranch;
use App\Models\CompanyMember;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Who is buying: a person ordering for one branch of a business account.
 * Resolved from the branch_id on a quote or order; null means an ordinary consumer order.
 */
final class BuyerContext
{
    public function __construct(
        public readonly Company $company,
        public readonly CompanyBranch $branch,
        public readonly CompanyMember $member,
    ) {}

    /** @throws ValidationException when the person may not order for that branch */
    public static function resolve(User $user, ?int $branchId): ?self
    {
        if (! $branchId) {
            return null;
        }

        $branch = CompanyBranch::with('company.priceList')->find($branchId);
        $member = $branch ? $user->membershipOf($branch->company_id) : null;

        if (! $branch || ! $member || ! $member->canUseBranch($branch)) {
            throw ValidationException::withMessages(['branch_id' => __('api/business.branch_not_allowed')]);
        }

        if (! $member->role->canOrder()) {
            throw ValidationException::withMessages(['branch_id' => __('api/business.role_cannot_order')]);
        }

        if (! $branch->company->isActive()) {
            throw ValidationException::withMessages(['branch_id' => __('api/business.company_not_active')]);
        }

        if (! $branch->is_active) {
            throw ValidationException::withMessages(['branch_id' => __('api/business.branch_inactive')]);
        }

        return new self($branch->company, $branch, $member);
    }
}
