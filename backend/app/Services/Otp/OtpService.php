<?php

namespace App\Services\Otp;

use App\Models\OtpCode;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class OtpService
{
    public function __construct(protected OtpSender $sender) {}

    public function issue(string $phone, string $purpose = 'login', ?string $ip = null): OtpCode
    {
        $length = (int) config('menbaytak.otp.length');
        $code = $this->devCode() ?? str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);

        // Only one live code per phone and purpose
        OtpCode::where('phone', $phone)->where('purpose', $purpose)->usable()->update(['consumed_at' => now()]);

        $otp = OtpCode::create([
            'phone' => $phone,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'channel' => $this->sender->channel(),
            'ip_address' => $ip,
            'expires_at' => now()->addMinutes((int) config('menbaytak.otp.ttl_minutes')),
        ]);

        $this->sender->send($phone, $code);

        return $otp;
    }

    /** @throws ValidationException */
    public function verify(string $phone, string $code, string $purpose = 'login'): void
    {
        $otp = OtpCode::where('phone', $phone)->where('purpose', $purpose)->usable()->latest('id')->first();

        if (! $otp) {
            throw ValidationException::withMessages(['code' => __('auth.otp_expired')]);
        }

        if ($otp->attempts >= (int) config('menbaytak.otp.max_attempts')) {
            $otp->update(['consumed_at' => now()]);

            throw ValidationException::withMessages(['code' => __('auth.otp_too_many_attempts')]);
        }

        if (! Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');

            throw ValidationException::withMessages(['code' => __('auth.otp_invalid')]);
        }

        $otp->update(['consumed_at' => now()]);
    }

    protected function devCode(): ?string
    {
        $fixed = config('menbaytak.otp.dev_fixed_code');

        return app()->environment('local') && $fixed ? (string) $fixed : null;
    }
}
