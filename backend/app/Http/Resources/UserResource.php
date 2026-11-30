<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatsValues;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    use FormatsValues;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'avatar' => $this->url($this->avatar),
            'locale' => $this->locale,
            'default_mode' => $this->default_mode ?? 'customer', // mode the mobile app opens in
            'referral_code' => $this->referral_code,
            'needs_profile' => blank($this->name),
            'roles' => [
                'kitchen' => $this->whenLoaded('ownedKitchen', fn () => $this->ownedKitchen ? [
                    'id' => $this->ownedKitchen->id,
                    'status' => $this->ownedKitchen->status->value,
                ] : null),
                'driver' => $this->whenLoaded('driver', fn () => $this->driver ? [
                    'id' => $this->driver->id,
                    'status' => $this->driver->status->value,
                    'kyc_status' => $this->driver->kyc_status->value,
                ] : null),
            ],
            'wallet_balance' => $this->whenLoaded('wallet', fn () => $this->price($this->wallet?->balance ?? 0)),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
