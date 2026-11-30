<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Resources\AddressResource;
use App\Models\Zone;
use App\Services\Maps\MapsProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/** Saved addresses: a map pin plus building, floor, apartment and a landmark note. */
class AddressController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return AddressResource::collection($request->user()->addresses()->latest('is_default')->latest()->get());
    }

    public function store(Request $request, MapsProvider $maps): AddressResource
    {
        $data = $this->validated($request);

        if (empty($data['area']) && ($geo = $maps->reverseGeocode($data['lat'], $data['lng']))) {
            $data['area'] = $geo['area'];
        }

        $address = DB::transaction(function () use ($request, $data) {
            $user = $request->user();
            $isFirst = ! $user->addresses()->exists();

            if (($data['is_default'] ?? false) || $isFirst) {
                $user->addresses()->update(['is_default' => false]);
                $data['is_default'] = true;
            }

            return $user->addresses()->create($data + ['zone_id' => Zone::forPoint($data['lat'], $data['lng'])?->id]);
        });

        return new AddressResource($address);
    }

    public function update(Request $request, int $id): AddressResource
    {
        $address = $request->user()->addresses()->findOrFail($id);
        $data = $this->validated($request, partial: true);

        if (isset($data['lat'], $data['lng'])) {
            $data['zone_id'] = Zone::forPoint($data['lat'], $data['lng'])?->id;
        }

        if ($data['is_default'] ?? false) {
            $request->user()->addresses()->update(['is_default' => false]);
        }

        $address->update($data);

        return new AddressResource($address);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $request->user()->addresses()->findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    protected function validated(Request $request, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        $data = $request->validate([
            'label' => [$req, 'string', 'max:50'],
            'lat' => [$req, 'numeric', 'between:-90,90'],
            'lng' => [$req, 'numeric', 'between:-180,180'],
            'area' => ['nullable', 'string', 'max:120'],
            'street' => ['nullable', 'string', 'max:150'],
            'building' => ['nullable', 'string', 'max:150'],
            'floor' => ['nullable', 'string', 'max:20'],
            'apartment' => ['nullable', 'string', 'max:20'],
            'landmark' => ['nullable', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:20'],
            'voice_note' => ['nullable', 'file', 'mimetypes:audio/mpeg,audio/mp4,audio/aac,audio/x-m4a,audio/ogg,audio/webm', 'max:2048'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        if ($request->hasFile('voice_note')) {
            $data['voice_note'] = $request->file('voice_note')->store('voice-notes/'.$request->user()->id, 'local');
        }

        return $data;
    }
}
