<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Trust\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** After delivery: separate ratings for the kitchen and the driver. */
class ReviewController extends Controller
{
    public function store(Request $request, Order $order, ReviewService $reviews): JsonResponse
    {
        abort_unless($order->customer_id === $request->user()->id, 404);

        $data = $request->validate([
            'kitchen' => ['required', 'array'],
            'kitchen.rating' => ['required', 'integer', 'between:1,5'],
            'kitchen.taste' => ['nullable', 'integer', 'between:1,5'],
            'kitchen.portion' => ['nullable', 'integer', 'between:1,5'],
            'kitchen.packaging' => ['nullable', 'integer', 'between:1,5'],
            'kitchen.comment' => ['nullable', 'string', 'max:1000'],
            'kitchen.tag_ids' => ['sometimes', 'array'],
            'kitchen.tag_ids.*' => ['integer', 'exists:review_tags,id'],
            'kitchen.photos' => ['sometimes', 'array', 'max:4'],
            'kitchen.photos.*' => ['image', 'max:6144'],
            'driver' => ['nullable', 'array'],
            'driver.rating' => ['required_with:driver', 'integer', 'between:1,5'],
            'driver.on_time' => ['nullable', 'integer', 'between:1,5'],
            'driver.politeness' => ['nullable', 'integer', 'between:1,5'],
            'driver.comment' => ['nullable', 'string', 'max:1000'],
            'driver.tag_ids' => ['sometimes', 'array'],
            'driver.tag_ids.*' => ['integer', 'exists:review_tags,id'],
        ]);

        $created = $reviews->reviewByCustomer($order, $request->user(), $data);

        return response()->json(['message' => __('api/reviews.thanks'), 'data' => ['count' => count($created)]], 201);
    }
}
