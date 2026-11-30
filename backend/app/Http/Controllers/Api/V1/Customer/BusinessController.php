<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Enums\CompanyRole;
use App\Enums\CompanyStatus;
use App\Enums\CompanyType;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Company;
use App\Models\CompanyBranch;
use App\Models\CompanyMember;
use App\Models\Dish;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Business\BusinessBilling;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Business (B2B) accounts in the buyer app and web portal: register a business, manage its
 * branches and people, see contract prices, orders across branches, invoices and the statement.
 * Orders themselves go through POST /orders with a branch_id.
 */
class BusinessController extends Controller
{
    /** Every business account the person belongs to, with their role and the branches they may order for. */
    public function index(Request $request): JsonResponse
    {
        $memberships = $request->user()->companyMemberships()->with(['company.branches', 'company.priceList', 'company.receivableWallet'])->get();

        return response()->json(['data' => $memberships->map(fn (CompanyMember $m) => $this->present($m))->values()]);
    }

    /** Self-service sign-up: the account starts pending until operations approve it and set credit terms. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'legal_name' => ['nullable', 'string', 'max:150'],
            'type' => ['required', Rule::enum(CompanyType::class)],
            'tax_number' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'branch' => ['required', 'array'],
            ...$this->branchRules('branch.'),
        ]);

        $member = DB::transaction(function () use ($data, $request) {
            $company = Company::create([
                'status' => CompanyStatus::Pending,
                'payment_terms_days' => (int) platform('business.default_payment_terms_days', 30),
            ] + collect($data)->only(['name', 'legal_name', 'type', 'tax_number', 'email', 'phone'])->all());

            $company->branches()->create($data['branch']);

            return $company->memberships()->create(['user_id' => $request->user()->id, 'role' => CompanyRole::Owner]);
        });

        return response()->json([
            'message' => __('api/business.registered'),
            'data' => $this->present($member->load(['company.branches', 'company.priceList'])),
        ], 201);
    }

    public function show(Request $request, Company $company): JsonResponse
    {
        $member = $this->member($request, $company);

        return response()->json(['data' => $this->present($member->load(['company.branches', 'company.priceList', 'company.receivableWallet']))]);
    }

    // ---- Branches ---------------------------------------------------------

    public function storeBranch(Request $request, Company $company): JsonResponse
    {
        $this->owner($request, $company);
        $branch = $company->branches()->create($request->validate($this->branchRules()));

        return response()->json(['data' => $this->branch($branch)], 201);
    }

    public function updateBranch(Request $request, Company $company, CompanyBranch $branch): JsonResponse
    {
        $this->owner($request, $company);
        abort_unless($branch->company_id === $company->id, 404);

        $branch->update($request->validate($this->branchRules(partial: true) + ['is_active' => ['sometimes', 'boolean']]));

        return response()->json(['data' => $this->branch($branch)]);
    }

    // ---- People -----------------------------------------------------------

    public function members(Request $request, Company $company): JsonResponse
    {
        $this->member($request, $company);

        return response()->json(['data' => $company->memberships()->with(['user', 'branch'])->get()->map(fn (CompanyMember $m) => [
            'id' => $m->id,
            'name' => $m->user?->name,
            'phone' => $m->user?->phone,
            'role' => $m->role->value,
            'branch_id' => $m->branch_id,
            'branch' => $m->branch?->name,
        ])]);
    }

    /** Add a colleague who already has an account (by phone). */
    public function addMember(Request $request, Company $company): JsonResponse
    {
        $this->owner($request, $company);
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'role' => ['required', Rule::enum(CompanyRole::class)],
            'branch_id' => ['nullable', 'integer', Rule::exists('company_branches', 'id')->where('company_id', $company->id)],
        ]);

        $user = User::where('phone', $data['phone'])->first();

        if (! $user) {
            throw ValidationException::withMessages(['phone' => __('api/business.member_not_found')]);
        }

        if ($company->memberships()->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages(['phone' => __('api/business.member_exists')]);
        }

        $member = $company->memberships()->create(['user_id' => $user->id, 'role' => $data['role'], 'branch_id' => $data['branch_id'] ?? null]);

        return response()->json(['data' => ['id' => $member->id, 'name' => $user->name, 'role' => $member->role->value, 'branch_id' => $member->branch_id]], 201);
    }

    public function updateMember(Request $request, Company $company, CompanyMember $member): JsonResponse
    {
        $this->owner($request, $company);
        abort_unless($member->company_id === $company->id, 404);

        $data = $request->validate([
            'role' => ['sometimes', Rule::enum(CompanyRole::class)],
            'branch_id' => ['sometimes', 'nullable', 'integer', Rule::exists('company_branches', 'id')->where('company_id', $company->id)],
        ]);

        if (isset($data['role']) && $data['role'] !== CompanyRole::Owner->value) {
            $this->keepAnOwner($company, $member);
        }

        $member->update($data);

        return response()->json(['data' => ['id' => $member->id, 'role' => $member->role->value, 'branch_id' => $member->branch_id]]);
    }

    public function removeMember(Request $request, Company $company, CompanyMember $member): JsonResponse
    {
        $this->owner($request, $company);
        abort_unless($member->company_id === $company->id, 404);

        $this->keepAnOwner($company, $member);
        $member->delete();

        return response()->json(null, 204);
    }

    // ---- Buying -----------------------------------------------------------

    /** The account's contract prices for one supplier's products (dish_id => unit price per quantity tier). */
    public function prices(Request $request, Company $company): JsonResponse
    {
        $this->member($request, $company);
        $request->validate(['kitchen_id' => ['required', 'integer']]);

        $list = $company->priceList?->isCurrentlyValid() ? $company->priceList : null;
        $dishes = Dish::where('kitchen_id', $request->integer('kitchen_id'))->where('status', 'active')->get(['id', 'price']);

        $items = $list ? $list->items()->whereIn('dish_id', $dishes->pluck('id'))->orderBy('min_quantity')->get()->groupBy('dish_id') : collect();

        return response()->json(['data' => [
            'price_list' => $list?->name,
            'default_discount_percent' => (float) ($list?->default_discount_percent ?? 0),
            'prices' => $dishes->mapWithKeys(fn (Dish $d) => [$d->id => [
                'catalogue_price' => (float) $d->price,
                'price' => $list?->priceFor($d, 1) ?? (float) $d->price,
                'tiers' => ($items[$d->id] ?? collect())->map(fn ($i) => ['min_quantity' => $i->min_quantity, 'price' => (float) $i->price])->values(),
            ]]),
        ]]);
    }

    /** Orders across the account (members tied to one branch see that branch only). */
    public function orders(Request $request, Company $company)
    {
        $member = $this->member($request, $company);

        $orders = $company->orders()
            ->with(['kitchen', 'items', 'branch', 'company', 'invoice'])
            ->when($member->branch_id, fn ($q) => $q->where('branch_id', $member->branch_id))
            ->when($request->query('branch_id'), fn ($q, $id) => $q->where('branch_id', $id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()
            ->paginate(20);

        return OrderResource::collectionFor($orders, 'customer');
    }

    // ---- Account ----------------------------------------------------------

    public function invoices(Request $request, Company $company): JsonResponse
    {
        $this->member($request, $company);

        $invoices = $company->invoices()->where('type', 'order')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()
            ->paginate(30);

        return response()->json([
            'data' => collect($invoices->items())->map(fn (Invoice $i) => $this->invoice($i)),
            'meta' => ['current_page' => $invoices->currentPage(), 'last_page' => $invoices->lastPage(), 'total' => $invoices->total()],
        ]);
    }

    public function showInvoice(Request $request, Company $company, Invoice $invoice): JsonResponse
    {
        $this->member($request, $company);
        abort_unless($invoice->billable_type === 'company' && $invoice->billable_id === $company->id, 404);

        return response()->json(['data' => $this->invoice($invoice) + [
            'lines' => $invoice->lines,
            'subtotal' => (float) $invoice->subtotal,
            'discount' => (float) $invoice->discount,
            'tax' => (float) $invoice->tax,
            'order_id' => $invoice->order_id,
            'company' => [
                'name' => $company->name,
                'legal_name' => $company->legal_name,
                'tax_number' => $company->tax_number,
            ],
        ]]);
    }

    public function statement(Request $request, Company $company, BusinessBilling $billing): JsonResponse
    {
        $this->member($request, $company);
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $from = isset($data['from']) ? Carbon::parse($data['from']) : now()->startOfMonth();
        $to = isset($data['to']) ? Carbon::parse($data['to']) : now();

        return response()->json(['data' => $billing->statement($company, $from, $to)]);
    }

    // ---- Helpers ----------------------------------------------------------

    protected function member(Request $request, Company $company): CompanyMember
    {
        $member = $request->user()->membershipOf($company->id);
        abort_unless($member, 404);

        return $member;
    }

    protected function owner(Request $request, Company $company): CompanyMember
    {
        $member = $this->member($request, $company);
        abort_unless($member->role->canManage(), 403, __('api/business.owner_only'));

        return $member;
    }

    protected function keepAnOwner(Company $company, CompanyMember $member): void
    {
        if ($member->role === CompanyRole::Owner && $company->memberships()->where('role', CompanyRole::Owner)->count() <= 1) {
            throw ValidationException::withMessages(['member' => __('api/business.cannot_remove_last_owner')]);
        }
    }

    protected function branchRules(string $prefix = '', bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return [
            "{$prefix}name" => [$req, 'string', 'max:100'],
            "{$prefix}contact_name" => ['nullable', 'string', 'max:100'],
            "{$prefix}contact_phone" => ['nullable', 'string', 'max:30'],
            "{$prefix}area" => ['nullable', 'string', 'max:100'],
            "{$prefix}street" => ['nullable', 'string', 'max:150'],
            "{$prefix}building" => ['nullable', 'string', 'max:100'],
            "{$prefix}floor" => ['nullable', 'string', 'max:20'],
            "{$prefix}directions" => ['nullable', 'string', 'max:500'],
            "{$prefix}lat" => [$req, 'numeric', 'between:-90,90'],
            "{$prefix}lng" => [$req, 'numeric', 'between:-180,180'],
        ];
    }

    protected function present(CompanyMember $m): array
    {
        $company = $m->company;
        $branches = $company->branches->when($m->branch_id, fn ($c) => $c->where('id', $m->branch_id));

        return [
            'id' => $company->id,
            'name' => $company->name,
            'type' => $company->type->value,
            'status' => $company->status->value,
            'my_role' => $m->role->value,
            'can_order' => $m->role->canOrder() && $company->isActive(),
            'price_list' => $company->priceList?->name,
            'tax_exempt' => $company->tax_exempt,
            'credit' => [
                'limit' => (float) $company->credit_limit,
                'owed' => $company->balanceOwed(),
                'pending_orders' => $company->pendingCreditOrders(),
                'available' => $company->availableCredit(),
                'payment_terms_days' => $company->payment_terms_days,
                'has_overdue' => $company->hasOverdueInvoices(),
            ],
            'branches' => $branches->values()->map(fn (CompanyBranch $b) => $this->branch($b)),
        ];
    }

    protected function branch(CompanyBranch $b): array
    {
        return $b->only(['id', 'name', 'contact_name', 'contact_phone', 'area', 'street', 'building', 'floor', 'directions', 'lat', 'lng', 'is_active']);
    }

    protected function invoice(Invoice $i): array
    {
        return [
            'id' => $i->id,
            'number' => $i->number,
            'status' => $i->status,
            'total' => (float) $i->total,
            'amount_paid' => (float) $i->amount_paid,
            'balance_due' => $i->balanceDue(),
            'issued_at' => $i->created_at?->toIso8601String(),
            'due_at' => $i->due_at?->toDateString(),
            'overdue' => $i->isOverdue(),
            'paid_at' => $i->paid_at?->toIso8601String(),
        ];
    }
}
