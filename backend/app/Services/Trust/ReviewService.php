<?php

namespace App\Services\Trust;

use App\Models\Driver;
use App\Models\Kitchen;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Two-way, per-party ratings. Only delivered orders, once per party, within the window.
 * Scores are a rolling average weighted toward recent orders.
 */
class ReviewService
{
    /** @return list<Review> */
    public function reviewByCustomer(Order $order, User $customer, array $data): array
    {
        $this->assertReviewable($order);

        return DB::transaction(function () use ($order, $customer, $data) {
            $created = [];

            $created[] = $this->create($order, $customer, 'customer', $order->kitchen, $data['kitchen'], [
                'taste' => $data['kitchen']['taste'] ?? null,
                'portion' => $data['kitchen']['portion'] ?? null,
                'packaging' => $data['kitchen']['packaging'] ?? null,
            ]);

            if (! empty($data['driver']) && ($driver = $order->delivery?->driver)) {
                $created[] = $this->create($order, $customer, 'customer', $driver, $data['driver'], [
                    'on_time' => $data['driver']['on_time'] ?? null,
                    'politeness' => $data['driver']['politeness'] ?? null,
                ]);
            }

            return $created;
        });
    }

    /** Driver rates the customer and the kitchen (wait time, packaging). */
    public function reviewByDriver(Order $order, Driver $driver, array $data): array
    {
        $this->assertReviewable($order);
        abort_unless($order->delivery?->driver_id === $driver->id, 404);

        return DB::transaction(function () use ($order, $driver, $data) {
            $created = [];

            if (! empty($data['kitchen'])) {
                $created[] = $this->create($order, $driver->user, 'driver', $order->kitchen, $data['kitchen'], [
                    'wait_time' => $data['kitchen']['wait_time'] ?? null,
                    'packaging' => $data['kitchen']['packaging'] ?? null,
                ]);
            }

            if (! empty($data['customer'])) {
                $created[] = $this->create($order, $driver->user, 'driver', $order->customer, $data['customer'], []);
            }

            return $created;
        });
    }

    public function reply(Review $review, User $author, string $body): void
    {
        $review->reply()->updateOrCreate([], ['user_id' => $author->id, 'body' => $body]);
    }

    /** Recompute a kitchen's or driver's cached score; recent ratings count double. */
    public function refreshScore(Model $subject): void
    {
        $recentDays = (int) platform('reviews.recent_weight_days');

        $row = Review::where('reviewable_type', $subject->getMorphClass())
            ->where('reviewable_id', $subject->getKey())
            ->where('is_hidden', false)
            ->selectRaw('COUNT(*) AS n, SUM(rating * IF(created_at >= ?, 2, 1)) AS weighted, SUM(IF(created_at >= ?, 2, 1)) AS weights', [
                now()->subDays($recentDays), now()->subDays($recentDays),
            ])
            ->first();

        $subject->forceFill([
            'rating_count' => (int) $row->n,
            'rating_avg' => $row->weights ? round($row->weighted / $row->weights, 2) : 0,
        ])->save();
    }

    protected function create(Order $order, User $reviewer, string $role, Model $target, array $input, array $subRatings): Review
    {
        $exists = Review::where('order_id', $order->id)
            ->where('reviewer_id', $reviewer->id)
            ->where('reviewable_type', $target->getMorphClass())
            ->where('reviewable_id', $target->getKey())
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['review' => __('api/reviews.already_rated')]);
        }

        $photos = [];
        foreach ($input['photos'] ?? [] as $photo) {
            $photos[] = $photo->store("reviews/{$order->id}", 'public');
        }

        $review = Review::create([
            'order_id' => $order->id,
            'reviewer_id' => $reviewer->id,
            'reviewer_role' => $role,
            'reviewable_type' => $target->getMorphClass(),
            'reviewable_id' => $target->getKey(),
            'rating' => $input['rating'],
            'sub_ratings' => array_filter($subRatings) ?: null,
            'comment' => $input['comment'] ?? null,
            'photos' => $photos ?: null,
        ]);

        if (! empty($input['tag_ids'])) {
            $review->tags()->sync($input['tag_ids']);
        }

        if ($target instanceof Kitchen || $target instanceof Driver) {
            $this->refreshScore($target);
        }

        return $review;
    }

    protected function assertReviewable(Order $order): void
    {
        if (! $order->isReviewable()) {
            throw ValidationException::withMessages(['order' => __('api/reviews.not_reviewable', ['days' => platform('reviews.window_days')])]);
        }
    }
}
