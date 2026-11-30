<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\RefreshToken;
use App\Services\Otp\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user()->load(['ownedKitchen', 'driver', 'wallet']));
    }

    public function update(Request $request): UserResource
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'email' => ['sometimes', 'nullable', 'email', Rule::unique('users')->ignore($user->id)],
            'locale' => ['sometimes', Rule::in(config('menbaytak.locales'))],
            'default_mode' => ['sometimes', Rule::in(['customer', 'kitchen', 'driver'])],
            'avatar' => ['sometimes', 'image', 'max:4096'],
        ]);

        if ($request->hasFile('avatar')) {
            $data['avatar'] = $request->file('avatar')->store("avatars/{$user->id}", 'public');
        }

        $user->update($data);

        return new UserResource($user);
    }

    /** Adds or changes the phone number (required before ordering for Google/Apple accounts). */
    public function requestPhone(Request $request, OtpService $otp): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/', Rule::unique('users', 'phone')->ignore($request->user()->id)],
        ]);

        $otp->issue($data['phone'], 'phone_change', $request->ip());

        return response()->json(['message' => __('auth.otp_sent')]);
    }

    public function verifyPhone(Request $request, OtpService $otp): UserResource
    {
        $data = $request->validate([
            'phone' => ['required', 'string', Rule::unique('users', 'phone')->ignore($request->user()->id)],
            'code' => ['required', 'string'],
        ]);

        $otp->verify($data['phone'], $data['code'], 'phone_change');

        $request->user()->forceFill(['phone' => $data['phone'], 'phone_verified_at' => now()])->save();

        return new UserResource($request->user());
    }

    public function updatePushToken(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'string'],
            'push_token' => ['required', 'string', 'max:512'],
        ]);

        $request->user()->devices()->where('device_id', $data['device_id'])->update(['push_token' => $data['push_token']]);

        return response()->json(['message' => 'ok']);
    }

    /** Devices with remote sign-out. */
    public function devices(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $request->user()->devices()->latest('last_active_at')->get(['id', 'app', 'platform', 'name', 'app_version', 'last_active_at']),
        ]);
    }

    public function revokeDevice(Request $request, int $deviceId): JsonResponse
    {
        $device = $request->user()->devices()->findOrFail($deviceId);

        $request->user()->tokens()->where('name', "{$device->app}:{$device->id}")->delete();
        RefreshToken::where('device_id', $device->id)->update(['revoked_at' => now()]);
        $device->delete();

        return response()->json(['message' => __('auth.device_signed_out')]);
    }

    /** In-app account deletion (App Store / Play requirement). Order history is anonymised, not lost. */
    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->orders()->whereIn('status', OrderStatus::active())->exists()) {
            abort(422, __('auth.delete_active_orders'));
        }

        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            RefreshToken::where('user_id', $user->id)->delete();
            $user->devices()->delete();
            $user->addresses()->delete();

            $user->forceFill([
                'name' => 'Deleted user',
                'phone' => null,
                'email' => null,
                'avatar' => null,
                'google_id' => null,
                'apple_id' => null,
            ])->save();

            $user->delete();
        });

        return response()->json(['message' => __('auth.account_deleted')]);
    }
}
