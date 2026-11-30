<?php

use App\Models\Setting;

if (! function_exists('platform')) {
    /**
     * Read a business rule: the admin-edited value in `settings` wins,
     * otherwise the default from config/menbaytak.php.
     *
     *   platform('dispatch.offer_timeout_seconds')
     */
    function platform(string $key, mixed $default = null): mixed
    {
        return Setting::value($key, config("menbaytak.{$key}", $default));
    }
}

if (! function_exists('money')) {
    function money(float|string|null $amount, string $currency = 'USD'): string
    {
        $amount = (float) $amount;

        return $currency === 'LBP'
            ? number_format($amount, 0).' L.L.'
            : '$'.number_format($amount, 2);
    }
}
