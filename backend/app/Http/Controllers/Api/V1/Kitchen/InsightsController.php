<?php

namespace App\Http\Controllers\Api\V1\Kitchen;

use App\Enums\OrderStatus;
use App\Enums\WalletType;
use App\Models\Review;
use App\Services\Ledger\Ledger;
use App\Services\Reports\KitchenReport;
use App\Services\Trust\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Reports, reviews with public replies, earnings and payouts. */
class InsightsController extends KitchenController
{
    public function report(Request $request, KitchenReport $report): JsonResponse
    {
        $kitchen = $this->kitchen($request, 'reports');

        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'group' => ['nullable', 'in:day,week,month'],
        ]);

        // Full reports from the Pro plan; Starter gets the basic sales summary
        $full = (bool) $kitchen->plan()?->allows('full_reports');

        return response()->json(['data' => $report->build(
            $kitchen,
            isset($data['from']) ? now()->parse($data['from'])->startOfDay() : now()->subDays(29)->startOfDay(),
            isset($data['to']) ? now()->parse($data['to'])->endOfDay() : now()->endOfDay(),
            $data['group'] ?? 'day',
            $full,
        )]);
    }

    public function reviews(Request $request): JsonResponse
    {
        $kitchen = $this->kitchen($request);

        $reviews = $kitchen->reviews()->visible()->with(['tags', 'reply', 'order:id,number'])->latest()->paginate(20);

        return response()->json($reviews->through(fn (Review $r) => [
            'id' => $r->id,
            'order_number' => $r->order?->number,
            'reviewer_role' => $r->reviewer_role,
            'rating' => $r->rating,
            'sub_ratings' => $r->sub_ratings,
            'comment' => $r->comment,
            'tags' => $r->tags->pluck('name'),
            'reply' => $r->reply?->body,
            'created_at' => $r->created_at->toIso8601String(),
        ]));
    }

    public function reply(Request $request, Review $review, ReviewService $reviews): JsonResponse
    {
        $kitchen = $this->kitchen($request);
        abort_unless($review->reviewable_type === 'kitchen' && $review->reviewable_id === $kitchen->id, 404);

        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        $reviews->reply($review, $request->user(), $data['body']);

        return response()->json(['message' => 'ok']);
    }

    public function earnings(Request $request, Ledger $ledger): JsonResponse
    {
        $kitchen = $this->kitchen($request, 'reports');
        $wallet = $ledger->wallet($kitchen, WalletType::KitchenEarnings);

        return response()->json(['data' => [
            'balance' => (float) $wallet->balance,
            'pending_cash_orders' => $kitchen->orders()->where('status', OrderStatus::OnTheWay)->where('payment_method', 'cash')->count(),
            'payouts' => $kitchen->payouts()->latest()->limit(20)->get(['id', 'number', 'amount', 'method', 'status', 'period_start', 'period_end', 'paid_at']),
            'entries' => $wallet->entries()->with('transaction:id,type,description,reference_type,reference_id')->latest('id')->limit(100)->get()->map(fn ($e) => [
                'amount' => (float) $e->amount,
                'balance_after' => (float) $e->balance_after,
                'type' => $e->transaction->type,
                'description' => $e->transaction->description,
                'at' => $e->created_at?->toIso8601String(),
            ]),
        ]]);
    }
}
