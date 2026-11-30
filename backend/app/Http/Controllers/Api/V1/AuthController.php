<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Device;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Auth\SocialIdentity;
use App\Services\Otp\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Phone + one-time code for every app. Short-lived access token (Sanctum) plus a rotating
 * refresh token bound to the device.
 *
 * Apps: `mobile` is the single Men Baytak app (customer, kitchen and driver modes in one);
 * `web` is the website and kitchen dashboard. customer/kitchen/driver remain for older builds.
 */
class AuthController extends Controller
{
    public const APPS = ['mobile', 'customer', 'kitchen', 'driver', 'web'];

    /** Endpoint groups each app's token opens (checked by the `app:` route middleware). */
    public const ABILITIES = [
        'mobile' => ['app:customer', 'app:kitchen', 'app:driver'],
        'web' => ['app:web'],
        'customer' => ['app:customer'],
        'kitchen' => ['app:kitchen'],
        'driver' => ['app:driver'],
    ];

    public function __construct(protected OtpService $otp) {}

    public function requestOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
        ]);

        $user = User::where('phone', $data['phone'])->first();

        if ($user && $user->status === UserStatus::Blocked) {
            throw ValidationException::withMessages(['phone' => __('auth.account_blocked')]);
        }

        $this->otp->issue($data['phone'], 'login', $request->ip());

        return response()->json([
            'message' => __('auth.otp_sent'),
            'expires_in' => (int) config('menbaytak.otp.ttl_minutes') * 60,
            'resend_in' => (int) config('menbaytak.otp.resend_seconds'),
            'is_new_user' => ! $user,
        ]);
    }

    public function verifyOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'code' => ['required', 'string', 'size:'.config('menbaytak.otp.length')],
            'app' => ['required', Rule::in(self::APPS)],
            'device_id' => ['required', 'string', 'max:191'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'platform' => ['required', Rule::in(['android', 'ios', 'web'])],
            'push_token' => ['nullable', 'string', 'max:512'],
            'app_version' => ['nullable', 'string', 'max:20'],
            'name' => ['nullable', 'string', 'max:100'],
            'locale' => ['nullable', Rule::in(config('menbaytak.locales'))],
            'referral_code' => ['nullable', 'string', 'max:12'],
        ]);

        $this->otp->verify($data['phone'], $data['code']);

        [$user, $isNew] = DB::transaction(function () use ($data) {
            $user = User::where('phone', $data['phone'])->first();
            $isNew = ! $user;

            if ($isNew) {
                $user = User::create([
                    'phone' => $data['phone'],
                    'name' => $data['name'] ?? '',
                    'locale' => $data['locale'] ?? app()->getLocale(),
                    'referred_by_id' => isset($data['referral_code'])
                        ? User::where('referral_code', strtoupper($data['referral_code']))->value('id')
                        : null,
                ]);
            }

            $user->forceFill(['phone_verified_at' => $user->phone_verified_at ?? now(), 'last_seen_at' => now()])->save();

            return [$user, $isNew];
        });

        if (! $user->isActive()) {
            throw ValidationException::withMessages(['phone' => __('auth.account_suspended')]);
        }

        $device = $this->registerDevice($user, $data, $request);

        return response()->json($this->issueTokens($user, $device) + [
            'is_new_user' => $isNew,
            'user' => new UserResource($user->load(['ownedKitchen', 'driver'])),
        ]);
    }

    /**
     * Google / Apple sign-in. The ID token is verified with the provider's keys; the account is
     * matched by provider id, then by verified email. Phone verification is still asked for
     * before ordering (`needs_phone`), because kitchens and drivers need a reachable number.
     */
    public function social(Request $request, SocialIdentity $identity): JsonResponse
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(['google', 'apple'])],
            'id_token' => ['required', 'string', 'max:4096'],
            'app' => ['required', Rule::in(['mobile', 'customer', 'web'])],
            'device_id' => ['required', 'string', 'max:191'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'platform' => ['required', Rule::in(['android', 'ios', 'web'])],
            'push_token' => ['nullable', 'string', 'max:512'],
            'app_version' => ['nullable', 'string', 'max:20'],
            'name' => ['nullable', 'string', 'max:100'], // Apple sends the name only on first sign-in
        ]);

        $profile = $identity->verify($data['provider'], $data['id_token']);
        $column = "{$data['provider']}_id";

        [$user, $isNew] = DB::transaction(function () use ($profile, $column, $data) {
            $user = User::where($column, $profile['id'])->first()
                ?? ($profile['email'] && $profile['email_verified'] ? User::where('email', $profile['email'])->where('is_staff', false)->first() : null);

            $isNew = ! $user;

            $user ??= User::create([
                'name' => $data['name'] ?? $profile['name'] ?? '',
                'email' => $profile['email_verified'] ? $profile['email'] : null,
                'locale' => app()->getLocale(),
            ]);

            $user->forceFill([$column => $profile['id'], 'last_seen_at' => now()])->save();

            return [$user, $isNew];
        });

        if (! $user->isActive()) {
            throw ValidationException::withMessages(['id_token' => __('auth.account_suspended')]);
        }

        $device = $this->registerDevice($user, $data, $request);

        return response()->json($this->issueTokens($user, $device) + [
            'is_new_user' => $isNew,
            'needs_phone' => ! $user->phone_verified_at,
            'user' => new UserResource($user->load(['ownedKitchen', 'driver'])),
        ]);
    }

    protected function registerDevice(User $user, array $data, Request $request): Device
    {
        return Device::updateOrCreate(
            ['user_id' => $user->id, 'app' => $data['app'], 'device_id' => $data['device_id']],
            [
                'platform' => $data['platform'],
                'name' => $data['device_name'] ?? null,
                'push_token' => $data['push_token'] ?? null,
                'app_version' => $data['app_version'] ?? null,
                'ip_address' => $request->ip(),
                'last_active_at' => now(),
            ],
        );
    }

    public function refresh(Request $request): JsonResponse
    {
        $data = $request->validate([
            'refresh_token' => ['required', 'string'],
            'device_id' => ['required', 'string'],
        ]);

        $token = RefreshToken::with(['user', 'device'])
            ->where('token_hash', hash('sha256', $data['refresh_token']))
            ->first();

        if (! $token || ! $token->isUsable() || $token->device?->device_id !== $data['device_id']) {
            // Reuse of a revoked token suggests theft: revoke the whole device session
            if ($token?->revoked_at) {
                RefreshToken::where('device_id', $token->device_id)->update(['revoked_at' => now()]);
            }

            abort(401, __('auth.session_expired'));
        }

        if (! $token->user->isActive()) {
            abort(403, __('auth.account_suspended'));
        }

        $token->update(['revoked_at' => now()]);
        $token->device->update(['last_active_at' => now()]);

        return response()->json($this->issueTokens($token->user, $token->device));
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $deviceId = $request->input('device_id');

        $user->currentAccessToken()?->delete();

        if ($deviceId) {
            $device = $user->devices()->where('device_id', $deviceId)->first();
            RefreshToken::where('device_id', $device?->id)->update(['revoked_at' => now()]);
            $device?->update(['push_token' => null]);
        }

        return response()->json(['message' => __('auth.logged_out')]);
    }

    protected function issueTokens(User $user, Device $device): array
    {
        // One live access token per device and app
        $name = "{$device->app}:{$device->id}";
        $user->tokens()->where('name', $name)->delete();

        $minutes = (int) config('menbaytak.auth.token_minutes');
        $access = $user->createToken($name, self::ABILITIES[$device->app] ?? ["app:{$device->app}"], now()->addMinutes($minutes));

        $plainRefresh = Str::random(64);
        RefreshToken::create([
            'user_id' => $user->id,
            'device_id' => $device->id,
            'token_hash' => hash('sha256', $plainRefresh),
            'expires_at' => now()->addDays((int) config('menbaytak.auth.refresh_days')),
        ]);

        return [
            'token_type' => 'Bearer',
            'access_token' => $access->plainTextToken,
            'expires_in' => $minutes * 60,
            'refresh_token' => $plainRefresh,
        ];
    }
}
