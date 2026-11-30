<?php

/*
|--------------------------------------------------------------------------
| Men Baytak business configuration
|--------------------------------------------------------------------------
| Defaults for platform rules. Values an operator changes day to day
| (timeouts, thresholds, fees) are also editable from the admin CMS via the
| `settings` table, which overrides these defaults at runtime.
*/

return [

    'locales' => explode(',', env('APP_SUPPORTED_LOCALES', 'ar,en')),

    'currency' => [
        'base' => env('CURRENCY_BASE', 'USD'),
        'secondary' => env('CURRENCY_SECONDARY', 'LBP'),
    ],

    'urls' => [
        'frontend' => env('FRONTEND_URL', 'http://localhost:3000'),
        'kitchen_dashboard' => env('KITCHEN_DASHBOARD_URL', 'http://localhost:3000/kitchen'),
    ],

    'auth' => [
        'token_minutes' => (int) env('API_TOKEN_EXPIRATION_MINUTES', 60),
        'refresh_days' => (int) env('API_REFRESH_TOKEN_DAYS', 30),
    ],

    'otp' => [
        'driver' => env('OTP_DRIVER', 'log'), // log | sms | whatsapp
        'length' => (int) env('OTP_LENGTH', 6),
        'ttl_minutes' => (int) env('OTP_TTL_MINUTES', 5),
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
        // Only honoured when APP_ENV=local, so the apps can be tested without SMS.
        'dev_fixed_code' => env('OTP_DEV_FIXED_CODE'),
        'resend_seconds' => 60,
        'max_per_hour' => 5,
    ],

    'kyc' => [
        'provider' => env('KYC_PROVIDER', 'manual'),
        'disk' => env('KYC_DISK', 'kyc'),
        'signed_url_minutes' => (int) env('KYC_SIGNED_URL_MINUTES', 5),
        'face_match_threshold' => 80,
        'rejected_documents_retention_days' => 90,
        'selfie_recheck_probability' => 0.15, // chance of a random selfie check when going online
    ],

    'orders' => [
        'kitchen_accept_timeout_seconds' => 300,  // auto-reject after 5 min
        'scheduled_release_minutes_before' => 90, // scheduled orders enter the flow this early
        'max_schedule_days_ahead' => 7,
        'new_account_cash_order_limit' => 3,      // fraud: cap on cash orders for new accounts...
        'new_account_cash_max_total' => 40,       // ...above this total
    ],

    'dispatch' => [
        'offer_timeout_seconds' => 30,
        'max_sequential_offers' => 3,
        'broadcast_timeout_seconds' => 90,
        'search_radius_km' => 5,
        'upcoming_radius_km' => 8,          // driver "Upcoming" tab: orders being prepared at nearby kitchens
        'arrive_before_ready_minutes' => 2, // driver should arrive just as the food is ready
        'average_speed_kmh' => 22,          // city speed used to time dispatch
        'max_active_jobs' => 2,
        'default_cash_limit' => 100,
        'location_ping_seconds' => 8,
        'location_retention_days' => 90,
        'weights' => [
            'distance' => 0.5,
            'rating' => 0.2,
            'acceptance' => 0.2,
            'load' => 0.1,
        ],
    ],

    'drivers' => [
        'min_rating_warning' => 4.2,
        'min_rating_suspend' => 3.8,
        'min_completion_rate' => 85,
        'min_ratings_before_enforcement' => 20,
        'days_to_improve' => 7,         // after a warning, suspension only if still below a week later
        'warning_cooldown_days' => 30,  // at most one warning per month
        'expiry_reminder_days' => [30, 7, 1],
    ],

    'reviews' => [
        'window_days' => 7,
        'min_count_to_show_score' => 5,
        'recent_weight_days' => 60, // ratings newer than this count double
    ],

    'subscriptions' => [
        'reminder_days_before' => [3, 1],
        'default_grace_days' => 5,
    ],

    // Added on top of prices (goods + delivery − discounts). 0 = no tax line. Business accounts can be tax-exempt.
    'tax' => [
        'rate' => 0,
        'name' => 'VAT',
    ],

    // Business (B2B) buying
    'business' => [
        'default_payment_terms_days' => 30,
        'block_credit_when_overdue' => true, // no new credit orders while an invoice is past due
    ],

    'payments' => [
        'pending_minutes' => 20, // unpaid online orders are cancelled after this
    ],

    'payouts' => [
        'kitchen_day' => 'monday', // weekly payout
        'minimum_amount' => 5,
    ],

    'admin' => [
        // Staff must set up an authenticator app before using the admin panel
        'mfa_required' => env('ADMIN_MFA_REQUIRED', true),
    ],

    // First super-admin, used by PlatformSeeder only
    'seed_admin' => [
        'name' => env('ADMIN_SEED_NAME', 'Super Admin'),
        'email' => env('ADMIN_SEED_EMAIL', 'admin@menbaytak.com'),
        'phone' => env('ADMIN_SEED_PHONE'),
        'password' => env('ADMIN_SEED_PASSWORD'),
    ],
];
