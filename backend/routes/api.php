<?php

use App\Http\Controllers\Api\V1;
use App\Http\Controllers\Api\V1\Customer;
use App\Http\Controllers\Api\V1\Driver;
use App\Http\Controllers\Api\V1\Kitchen;
use App\Http\Controllers\Api\V1\WebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Men Baytak API v1 — one API for the Customer, Kitchen and Driver apps,
| the customer website and the kitchen dashboard.
| Private WebSocket channels (Reverb) authorise at POST /api/v1/broadcasting/auth
| with the same Bearer token (registered in bootstrap/app.php).
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->middleware('throttle:api')->group(function () {

    // ---- Public ---------------------------------------------------------
    Route::get('meta', [V1\CatalogueController::class, 'meta']);
    Route::get('home', [V1\CatalogueController::class, 'home']);
    Route::get('kitchens', [V1\CatalogueController::class, 'kitchens']);
    Route::get('kitchens/{slug}', [V1\CatalogueController::class, 'kitchen']);
    Route::get('kitchens/{slug}/reviews', [V1\CatalogueController::class, 'kitchenReviews']);
    Route::get('dishes/{id}', [V1\CatalogueController::class, 'dish'])->whereNumber('id');
    Route::get('search', [V1\CatalogueController::class, 'search']);
    Route::get('pages/{slug}', [V1\CatalogueController::class, 'page']);
    Route::get('faqs', [V1\CatalogueController::class, 'faqs']);
    Route::get('sitemap', [V1\CatalogueController::class, 'sitemap']);
    Route::get('plans/{audience}', [V1\BillingController::class, 'plans'])->whereIn('audience', ['kitchen', 'driver']);

    // ---- Auth -----------------------------------------------------------
    Route::prefix('auth')->group(function () {
        Route::post('otp/request', [V1\AuthController::class, 'requestOtp'])->middleware('throttle:otp');
        Route::post('otp/verify', [V1\AuthController::class, 'verifyOtp'])->middleware('throttle:otp-verify');
        Route::post('refresh', [V1\AuthController::class, 'refresh'])->middleware('throttle:otp-verify');
        Route::post('social', [V1\AuthController::class, 'social'])->middleware('throttle:otp-verify');
    });

    // ---- Webhooks (signature-verified, no auth) ---------------------------
    Route::match(['get', 'post'], 'payments/whish/{payment:uuid}/callback', [WebhookController::class, 'whishCallback'])
        ->middleware('throttle:30,1')
        ->name('payments.whish.callback');
    Route::post('webhooks/kyc/{provider}', [WebhookController::class, 'kyc'])->name('webhooks.kyc');

    Route::middleware('auth:sanctum')->group(function () {

        // ---- Any signed-in user ----------------------------------------
        Route::post('auth/logout', [V1\AuthController::class, 'logout']);
        Route::get('me', [V1\AccountController::class, 'show']);
        Route::post('me', [V1\AccountController::class, 'update']); // POST: multipart avatar upload
        Route::delete('me', [V1\AccountController::class, 'destroy']);
        Route::put('me/push-token', [V1\AccountController::class, 'updatePushToken']);
        Route::post('me/phone', [V1\AccountController::class, 'requestPhone'])->middleware('throttle:otp');
        Route::post('me/phone/verify', [V1\AccountController::class, 'verifyPhone'])->middleware('throttle:otp-verify');
        Route::get('me/devices', [V1\AccountController::class, 'devices']);
        Route::delete('me/devices/{deviceId}', [V1\AccountController::class, 'revokeDevice'])->whereNumber('deviceId');

        // ---- Customer app & website ------------------------------------
        Route::middleware('app:customer,web')->group(function () {
            Route::apiResource('addresses', Customer\AddressController::class)->except('show')->parameters(['addresses' => 'id']);
            Route::post('addresses/{id}', [Customer\AddressController::class, 'update']); // multipart voice note

            // Business (B2B) accounts: orders go through POST /orders with a branch_id
            Route::prefix('business')->controller(Customer\BusinessController::class)->group(function () {
                Route::get('/', 'index');
                Route::post('/', 'store');
                Route::get('{company}', 'show');
                Route::post('{company}/branches', 'storeBranch');
                Route::put('{company}/branches/{branch}', 'updateBranch');
                Route::get('{company}/members', 'members');
                Route::post('{company}/members', 'addMember');
                Route::put('{company}/members/{member}', 'updateMember');
                Route::delete('{company}/members/{member}', 'removeMember');
                Route::get('{company}/prices', 'prices');
                Route::get('{company}/orders', 'orders');
                Route::get('{company}/invoices', 'invoices');
                Route::get('{company}/invoices/{invoice}', 'showInvoice');
                Route::get('{company}/statement', 'statement');
            });

            Route::post('orders/quote', [Customer\OrderController::class, 'quote']);
            Route::get('orders', [Customer\OrderController::class, 'index']);
            Route::post('orders', [Customer\OrderController::class, 'store']);
            Route::get('orders/{order}', [Customer\OrderController::class, 'show']);
            Route::post('orders/{order}/cancel', [Customer\OrderController::class, 'cancel']);
            Route::post('orders/{order}/payment/check', [Customer\OrderController::class, 'checkPayment']);
            Route::get('orders/{order}/reorder', [Customer\OrderController::class, 'reorder']);
            Route::post('orders/{order}/reviews', [Customer\ReviewController::class, 'store']);

            Route::get('favorites', [Customer\FavoriteController::class, 'index']);
            Route::post('favorites/toggle', [Customer\FavoriteController::class, 'toggle']);
            Route::get('wallet', [Customer\WalletController::class, 'show']);

            Route::get('tickets', [Customer\SupportController::class, 'index']);
            Route::post('tickets', [Customer\SupportController::class, 'store']);
            Route::get('tickets/{ticket}', [Customer\SupportController::class, 'show']);
            Route::post('tickets/{ticket}/messages', [Customer\SupportController::class, 'reply']);
        });

        // ---- Kitchen app & dashboard -----------------------------------
        Route::prefix('kitchen')->middleware('app:kitchen,web')->group(function () {
            Route::get('/', [Kitchen\StoreController::class, 'show']);
            Route::post('/', [Kitchen\StoreController::class, 'store']);
            Route::post('profile', [Kitchen\StoreController::class, 'update']); // multipart logo/cover
            Route::put('hours', [Kitchen\StoreController::class, 'updateHours']);
            Route::post('documents', [Kitchen\StoreController::class, 'uploadDocument']);
            Route::post('submit', [Kitchen\StoreController::class, 'submit']);
            Route::post('pause', [Kitchen\StoreController::class, 'pause']);
            Route::post('vacation', [Kitchen\StoreController::class, 'vacation']);

            Route::get('sections', [Kitchen\MenuController::class, 'sections']);
            Route::post('sections', [Kitchen\MenuController::class, 'saveSection']);
            Route::put('sections/{id}', [Kitchen\MenuController::class, 'saveSection'])->whereNumber('id');
            Route::delete('sections/{id}', [Kitchen\MenuController::class, 'deleteSection'])->whereNumber('id');
            Route::get('dishes', [Kitchen\MenuController::class, 'dishes']);
            Route::post('dishes', [Kitchen\MenuController::class, 'storeDish']);
            Route::put('dishes/{id}', [Kitchen\MenuController::class, 'updateDish'])->whereNumber('id');
            Route::patch('dishes/{id}', [Kitchen\MenuController::class, 'quickUpdate'])->whereNumber('id');
            Route::delete('dishes/{id}', [Kitchen\MenuController::class, 'deleteDish'])->whereNumber('id');
            Route::post('dishes/{id}/photos', [Kitchen\MenuController::class, 'uploadPhoto'])->whereNumber('id');
            Route::delete('dishes/{id}/photos/{photoId}', [Kitchen\MenuController::class, 'deletePhoto'])->whereNumber(['id', 'photoId']);

            Route::get('orders/board', [Kitchen\OrderController::class, 'board']);
            Route::get('orders/scheduled', [Kitchen\OrderController::class, 'scheduled']);
            Route::get('orders', [Kitchen\OrderController::class, 'index']);
            Route::get('orders/{order}', [Kitchen\OrderController::class, 'show']);
            Route::post('orders/{order}/accept', [Kitchen\OrderController::class, 'accept']);
            Route::post('orders/{order}/reject', [Kitchen\OrderController::class, 'reject']);
            Route::post('orders/{order}/prep-time', [Kitchen\OrderController::class, 'prepTime']);
            Route::post('orders/{order}/ready', [Kitchen\OrderController::class, 'ready']);
            Route::post('orders/{order}/complete', [Kitchen\OrderController::class, 'complete']);

            Route::get('report', [Kitchen\InsightsController::class, 'report']);
            Route::get('reviews', [Kitchen\InsightsController::class, 'reviews']);
            Route::post('reviews/{review}/reply', [Kitchen\InsightsController::class, 'reply']);
            Route::get('earnings', [Kitchen\InsightsController::class, 'earnings']);
        });

        // ---- Driver app --------------------------------------------------
        Route::prefix('driver')->middleware('app:driver')->group(function () {
            Route::get('onboarding', [Driver\OnboardingController::class, 'status']);
            Route::post('onboarding', [Driver\OnboardingController::class, 'register']);
            Route::post('onboarding/vehicle', [Driver\OnboardingController::class, 'vehicle']);
            Route::post('onboarding/documents', [Driver\OnboardingController::class, 'document']);
            Route::get('onboarding/kyc', [Driver\OnboardingController::class, 'kycConfig']);
            Route::post('onboarding/submit', [Driver\OnboardingController::class, 'submit']);

            Route::post('online', [Driver\ShiftController::class, 'online']);
            Route::post('offline', [Driver\ShiftController::class, 'offline']);
            Route::post('selfie-check', [Driver\ShiftController::class, 'selfie']);
            Route::post('location', [Driver\ShiftController::class, 'location'])->middleware('throttle:location');

            Route::get('offers', [Driver\JobController::class, 'offers']);
            Route::post('offers/{offer}/accept', [Driver\JobController::class, 'accept']);
            Route::post('offers/{offer}/decline', [Driver\JobController::class, 'decline']);
            Route::get('upcoming', [Driver\JobController::class, 'upcoming']);
            Route::get('jobs', [Driver\JobController::class, 'active']);
            Route::post('jobs/{delivery}/arrived-kitchen', [Driver\JobController::class, 'arrivedAtKitchen']);
            Route::post('jobs/{delivery}/pickup', [Driver\JobController::class, 'pickUp']);
            Route::post('jobs/{delivery}/arrived-customer', [Driver\JobController::class, 'arrivedAtCustomer']);
            Route::post('jobs/{delivery}/deliver', [Driver\JobController::class, 'deliver']);
            Route::post('jobs/{delivery}/fail', [Driver\JobController::class, 'fail']);
            Route::post('jobs/{delivery}/rate', [Driver\JobController::class, 'rate']);

            Route::get('earnings', [Driver\EarningsController::class, 'summary']);
            Route::get('trips', [Driver\EarningsController::class, 'trips']);
        });

        // ---- Subscriptions (kitchen owner / driver) --------------------
        Route::get('billing/{audience}', [V1\BillingController::class, 'show'])->whereIn('audience', ['kitchen', 'driver']);
        Route::post('billing/{audience}/plan', [V1\BillingController::class, 'changePlan'])->whereIn('audience', ['kitchen', 'driver']);
    });
});
