<?php

namespace App\Http\Controllers\Api\V1\Kitchen;

use App\Http\Controllers\Controller;
use App\Models\Kitchen;
use Illuminate\Http\Request;

/** Base for kitchen endpoints: resolves the caller's kitchen and checks helper permissions. */
abstract class KitchenController extends Controller
{
    protected function kitchen(Request $request, ?string $permission = null): Kitchen
    {
        $kitchen = $request->user()->currentKitchen();

        abort_unless($kitchen, 404, __('api/kitchen.not_found'));

        if ($permission) {
            abort_unless($kitchen->userCan($request->user(), $permission), 403, __('api/kitchen.no_permission'));
        }

        return $kitchen;
    }

    protected function ownerOnly(Request $request): Kitchen
    {
        $kitchen = $this->kitchen($request);

        abort_unless($kitchen->owner_id === $request->user()->id, 403, __('api/kitchen.owner_only'));

        return $kitchen;
    }
}
