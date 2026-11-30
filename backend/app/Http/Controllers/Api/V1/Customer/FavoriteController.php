<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Resources\DishCardResource;
use App\Http\Resources\KitchenCardResource;
use App\Models\Dish;
use App\Models\Kitchen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FavoriteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $favorites = $request->user()->favorites()->with('favoritable')->get();

        return response()->json(['data' => [
            'kitchens' => KitchenCardResource::collection(
                $favorites->where('favoritable_type', 'kitchen')->pluck('favoritable')->filter()->each->load(['badges', 'hours'])->values()
            ),
            'dishes' => DishCardResource::collection(
                $favorites->where('favoritable_type', 'dish')->pluck('favoritable')->filter()->each->load(['photos', 'coverPhoto', 'kitchen'])->values()
            ),
        ]]);
    }

    public function toggle(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['kitchen', 'dish'])],
            'id' => ['required', 'integer'],
        ]);

        $model = $data['type'] === 'kitchen' ? Kitchen::findOrFail($data['id']) : Dish::findOrFail($data['id']);
        $existing = $request->user()->favorites()
            ->where('favoritable_type', $data['type'])->where('favoritable_id', $model->id)->first();

        if ($existing) {
            $existing->delete();
        } else {
            $request->user()->favorites()->create(['favoritable_type' => $data['type'], 'favoritable_id' => $model->id]);
        }

        return response()->json(['data' => ['favorited' => ! $existing]]);
    }
}
