<?php

namespace App\Http\Resources;

use App\Models\Address;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Address */
class AddressResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'lat' => $this->lat,
            'lng' => $this->lng,
            'area' => $this->area,
            'street' => $this->street,
            'building' => $this->building,
            'floor' => $this->floor,
            'apartment' => $this->apartment,
            'landmark' => $this->landmark,
            'contact_phone' => $this->contact_phone,
            'has_voice_note' => (bool) $this->voice_note,
            'zone_id' => $this->zone_id,
            'is_serviceable' => (bool) $this->zone_id,
            'is_default' => $this->is_default,
        ];
    }
}
