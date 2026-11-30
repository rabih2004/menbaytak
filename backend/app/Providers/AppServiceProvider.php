<?php

namespace App\Providers;

use App\Models;
use App\Services\Kyc\KycProvider;
use App\Services\Kyc\ManualKycProvider;
use App\Services\Kyc\SumsubKycProvider;
use App\Services\Maps\GoogleMapsProvider;
use App\Services\Maps\MapsProvider;
use App\Services\Otp\OtpSender;
use App\Services\Otp\OtpSenderFactory;
use Filament\Schemas\Components\Component;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\BaseFilter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Provider-swappable integrations (Google Maps → Mapbox/HERE, manual KYC → Sumsub/Veriff)
        $this->app->singleton(MapsProvider::class, GoogleMapsProvider::class);
        $this->app->singleton(OtpSender::class, fn () => OtpSenderFactory::make(config('menbaytak.otp.driver')));
        $this->app->singleton(KycProvider::class, fn () => match (config('menbaytak.kyc.provider')) {
            'sumsub' => new SumsubKycProvider,
            default => new ManualKycProvider,
        });
    }

    public function boot(): void
    {
        // Short, stable type names in polymorphic columns instead of class names
        Relation::enforceMorphMap([
            'user' => Models\User::class,
            'kitchen' => Models\Kitchen::class,
            'driver' => Models\Driver::class,
            'dish' => Models\Dish::class,
            'order' => Models\Order::class,
            'invoice' => Models\Invoice::class,
            'review' => Models\Review::class,
            'payment' => Models\Payment::class,
            'payout' => Models\Payout::class,
            'refund' => Models\Refund::class,
            'subscription' => Models\Subscription::class,
            'kitchen_document' => Models\KitchenDocument::class,
            'driver_document' => Models\DriverDocument::class,
            'zone' => Models\Zone::class,
            'plan' => Models\Plan::class,
            'coupon' => Models\Coupon::class,
            'setting' => Models\Setting::class,
            'feature_flag' => Models\FeatureFlag::class,
            'ticket' => Models\Ticket::class,
            'delivery' => Models\Delivery::class,
            'company' => Models\Company::class,
            'company_branch' => Models\CompanyBranch::class,
            'price_list' => Models\PriceList::class,
        ]);

        $this->configureRateLimiting();
        $this->configureAdmin();
    }

    /** Admin labels pass through the translator, so lang/ar.json gives a full Arabic panel. */
    protected function configureAdmin(): void
    {
        Component::configureUsing(fn ($c) => method_exists($c, 'translateLabel') ? $c->translateLabel() : null);
        Column::configureUsing(fn ($c) => $c->translateLabel());
        BaseFilter::configureUsing(fn ($f) => $f->translateLabel());
    }

    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));

        // OTP: per phone and per IP, so one number can't be spammed and one IP can't enumerate
        RateLimiter::for('otp', fn (Request $request) => [
            Limit::perMinute(1)->by('otp-phone:'.$request->input('phone')),
            Limit::perHour((int) config('menbaytak.otp.max_per_hour'))->by('otp-phone-h:'.$request->input('phone')),
            Limit::perHour(20)->by('otp-ip:'.$request->ip()),
        ]);

        RateLimiter::for('otp-verify', fn (Request $request) => Limit::perMinute(10)->by('otp-verify:'.$request->ip()));

        // Driver GPS pings arrive every 5–10 s
        RateLimiter::for('location', fn (Request $request) => Limit::perMinute(30)->by('loc:'.$request->user()?->id));
    }
}
