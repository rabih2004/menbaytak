<?php

namespace Database\Seeders;

use App\Enums\StaffRole;
use App\Models\Allergen;
use App\Models\Badge;
use App\Models\Category;
use App\Models\Cuisine;
use App\Models\DietaryTag;
use App\Models\ExchangeRate;
use App\Models\Faq;
use App\Models\FeatureFlag;
use App\Models\Page;
use App\Models\Plan;
use App\Models\ReviewTag;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Launch configuration: safe to run in every environment (idempotent).
 */
class PlatformSeeder extends Seeder
{
    public function run(): void
    {
        $this->rolesAndPermissions();
        $this->superAdmin();
        $this->plans();
        $this->badges();
        $this->catalogue();
        $this->reviewTags();
        $this->zones();
        $this->settings();
        $this->content();
    }

    protected function rolesAndPermissions(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // Admin modules → which staff roles can use them
        $matrix = [
            'dashboard' => ['operations', 'support', 'finance', 'content', 'kyc_reviewer'],
            'live_operations' => ['operations', 'support'],
            'kitchens' => ['operations', 'support', 'content'],
            'kitchen_approval' => ['operations'],
            'drivers' => ['operations', 'support'],
            'kyc_review' => ['kyc_reviewer'],
            'customers' => ['operations', 'support'],
            'business_accounts' => ['operations', 'support', 'finance'],
            'price_lists' => ['operations', 'finance'],
            'orders' => ['operations', 'support', 'finance'],
            'refunds' => ['support', 'finance'],
            'catalogue' => ['content', 'operations'],
            'content' => ['content'],
            'pricing_zones' => ['operations'],
            'plans_finance' => ['finance'],
            'payouts' => ['finance'],
            'support' => ['support', 'operations'],
            'reviews_moderation' => ['support', 'content'],
            'reports' => ['operations', 'finance'],
            'settings' => [],
            'staff' => [],
        ];

        foreach (array_keys($matrix) as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        foreach (StaffRole::cases() as $role) {
            Role::findOrCreate($role->value, 'web');
        }

        Role::findByName('super_admin', 'web')->syncPermissions(array_keys($matrix));

        foreach (StaffRole::cases() as $role) {
            if ($role === StaffRole::SuperAdmin) {
                continue;
            }

            Role::findByName($role->value, 'web')->syncPermissions(
                collect($matrix)->filter(fn ($roles) => in_array($role->value, $roles, true))->keys()->all()
            );
        }

        // App-side roles (no admin access)
        foreach (['customer', 'kitchen_owner', 'kitchen_helper', 'driver'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    protected function superAdmin(): void
    {
        $seed = config('menbaytak.seed_admin');

        $admin = User::firstOrNew(['email' => $seed['email']]);

        if (! $admin->exists) {
            $admin->fill([
                'name' => $seed['name'],
                'phone' => $seed['phone'],
                'password' => $seed['password'] ?: str()->random(24),
                'locale' => 'en',
            ]);
            $admin->forceFill(['is_staff' => true, 'email_verified_at' => now()])->save();
        }

        $admin->assignRole(StaffRole::SuperAdmin->value);
    }

    protected function plans(): void
    {
        $plans = [
            [
                'audience' => 'kitchen', 'slug' => 'kitchen-starter', 'price' => 9, 'trial_days' => 60, 'sort' => 1,
                'name' => ['en' => 'Starter', 'ar' => 'البداية'],
                'description' => ['en' => 'For a cook testing the idea', 'ar' => 'لطبّاخ يجرّب الفكرة'],
                'features' => ['max_dishes' => 20, 'helper_accounts' => 0, 'promotions' => false, 'coupons' => false, 'scheduled_orders' => false, 'full_reports' => false, 'catering' => false, 'featured_placement' => false, 'advanced_analytics' => false],
            ],
            [
                'audience' => 'kitchen', 'slug' => 'kitchen-pro', 'price' => 19, 'trial_days' => 60, 'sort' => 2,
                'name' => ['en' => 'Pro', 'ar' => 'المحترف'],
                'description' => ['en' => 'For regular weekly sellers', 'ar' => 'للبائعين المنتظمين أسبوعياً'],
                'features' => ['max_dishes' => null, 'helper_accounts' => 1, 'promotions' => true, 'coupons' => true, 'scheduled_orders' => true, 'full_reports' => true, 'catering' => false, 'featured_placement' => false, 'advanced_analytics' => false],
            ],
            [
                'audience' => 'kitchen', 'slug' => 'kitchen-premium', 'price' => 39, 'trial_days' => 30, 'sort' => 3,
                'name' => ['en' => 'Premium', 'ar' => 'المميز'],
                'description' => ['en' => 'For established kitchens and caterers', 'ar' => 'للمطابخ الراسخة ومتعهدي الطعام'],
                'features' => ['max_dishes' => null, 'helper_accounts' => 5, 'promotions' => true, 'coupons' => true, 'scheduled_orders' => true, 'full_reports' => true, 'catering' => true, 'featured_placement' => true, 'advanced_analytics' => true],
            ],
            [
                'audience' => 'driver', 'slug' => 'driver-monthly', 'price' => 15, 'trial_days' => 30, 'sort' => 1,
                'name' => ['en' => 'Driver monthly', 'ar' => 'اشتراك السائق الشهري'],
                'description' => ['en' => 'Keep 100% of delivery fees and tips', 'ar' => 'احتفظ بكامل رسوم التوصيل والإكراميات'],
                'features' => [],
            ],
        ];

        foreach ($plans as $plan) {
            Plan::updateOrCreate(['slug' => $plan['slug']], $plan + ['currency' => 'USD', 'interval' => 'month', 'grace_days' => 5]);
        }
    }

    protected function badges(): void
    {
        $badges = [
            [Badge::VERIFIED, 'kitchen', 'Verified', 'موثّق', '#15803D', false],
            [Badge::KITCHEN_INSPECTED, 'kitchen', 'Kitchen inspected', 'مطبخ مُعاين', '#0E7490', false],
            [Badge::BACKGROUND_CHECKED, 'driver', 'Background checked', 'سجل عدلي نظيف', '#1D4ED8', false],
            [Badge::TOP_RATED, 'kitchen', 'Top rated', 'الأعلى تقييماً', '#B45309', true],
            [Badge::FAST_PREPARER, 'kitchen', 'Fast preparer', 'تحضير سريع', '#7C3AED', true],
        ];

        foreach ($badges as [$slug, $audience, $en, $ar, $color, $auto]) {
            Badge::updateOrCreate(['slug' => $slug], [
                'audience' => $audience, 'name' => ['en' => $en, 'ar' => $ar], 'color' => $color, 'is_automatic' => $auto,
            ]);
        }
    }

    protected function catalogue(): void
    {
        $categories = [
            ['main-dishes', 'Main dishes', 'أطباق رئيسية', 'utensils'],
            ['appetizers', 'Appetizers', 'مقبلات', 'salad'],
            ['desserts', 'Desserts', 'حلويات', 'cake'],
            ['pastries', 'Pastries', 'معجنات', 'croissant'],
            ['mouneh', 'Mouneh & preserves', 'مونة', 'jar'],
            ['healthy', 'Healthy', 'صحي', 'leaf'],
            ['kids', 'Kids', 'للأطفال', 'smile'],
        ];

        foreach ($categories as $i => [$slug, $en, $ar, $icon]) {
            Category::updateOrCreate(['slug' => $slug], ['name' => ['en' => $en, 'ar' => $ar], 'icon' => $icon, 'sort' => $i]);
        }

        // Seasonal collection (Phase 1): inactive until the admin sets its dates
        Category::updateOrCreate(['slug' => 'ramadan'], [
            'name' => ['en' => 'Ramadan iftar & suhoor', 'ar' => 'إفطار وسحور رمضان'],
            'icon' => 'moon', 'is_seasonal' => true, 'is_active' => false, 'sort' => 100,
        ]);

        foreach ([['lebanese', 'Lebanese', 'لبناني'], ['syrian', 'Syrian', 'سوري'], ['armenian', 'Armenian', 'أرمني'], ['palestinian', 'Palestinian', 'فلسطيني'], ['international', 'International', 'عالمي'], ['healthy', 'Healthy', 'صحي']] as $i => [$slug, $en, $ar]) {
            Cuisine::updateOrCreate(['slug' => $slug], ['name' => ['en' => $en, 'ar' => $ar], 'sort' => $i]);
        }

        foreach ([['vegetarian', 'Vegetarian', 'نباتي'], ['vegan', 'Vegan', 'نباتي صرف'], ['gluten-free', 'Gluten-free', 'خالٍ من الغلوتين'], ['low-carb', 'Low carb', 'قليل الكربوهيدرات'], ['spicy', 'Spicy', 'حار'], ['fasting', 'Lenten / fasting', 'صيامي']] as [$slug, $en, $ar]) {
            DietaryTag::updateOrCreate(['slug' => $slug], ['name' => ['en' => $en, 'ar' => $ar]]);
        }

        foreach ([['gluten', 'Gluten', 'غلوتين'], ['dairy', 'Dairy', 'ألبان'], ['eggs', 'Eggs', 'بيض'], ['nuts', 'Tree nuts', 'مكسرات'], ['peanuts', 'Peanuts', 'فول سوداني'], ['sesame', 'Sesame', 'سمسم'], ['fish', 'Fish', 'سمك'], ['shellfish', 'Shellfish', 'قشريات'], ['soy', 'Soy', 'صويا']] as [$slug, $en, $ar]) {
            Allergen::updateOrCreate(['slug' => $slug], ['name' => ['en' => $en, 'ar' => $ar]]);
        }
    }

    protected function reviewTags(): void
    {
        $tags = [
            ['kitchen', 'positive', 'tasty', 'Delicious', 'طيب كتير'],
            ['kitchen', 'positive', 'generous-portion', 'Generous portion', 'كمية كريمة'],
            ['kitchen', 'positive', 'like-home', 'Tastes like home', 'طعمة البيت'],
            ['kitchen', 'positive', 'neat-packaging', 'Neat packaging', 'تغليف مرتب'],
            ['kitchen', 'negative', 'cold-food', 'Arrived cold', 'وصل بارداً'],
            ['kitchen', 'negative', 'small-portion', 'Small portion', 'كمية قليلة'],
            ['driver', 'positive', 'on-time', 'On time', 'في الوقت'],
            ['driver', 'positive', 'polite', 'Polite', 'مهذب'],
            ['driver', 'negative', 'late', 'Late', 'متأخر'],
            ['customer', 'positive', 'ready-at-door', 'Ready at the door', 'جاهز عند الباب'],
            ['customer', 'negative', 'hard-to-find', 'Hard to find', 'صعب الإيجاد'],
        ];

        foreach ($tags as [$target, $sentiment, $slug, $en, $ar]) {
            ReviewTag::updateOrCreate(['slug' => $slug], ['target' => $target, 'sentiment' => $sentiment, 'name' => ['en' => $en, 'ar' => $ar]]);
        }
    }

    /** Beirut pilot: neighbouring areas as non-overlapping polygons ([lng, lat]). */
    protected function zones(): void
    {
        $zones = [
            ['ras-beirut', 'Ras Beirut & Hamra', 'رأس بيروت والحمرا', [35.470, 33.890, 35.495, 33.905], '#C2410C'],
            ['verdun', 'Verdun & Mar Elias', 'فردان ومار الياس', [35.470, 33.877, 35.495, 33.890], '#B45309'],
            ['downtown', 'Downtown & Bachoura', 'وسط البلد والبسطة', [35.495, 33.880, 35.513, 33.905], '#15803D'],
            ['achrafieh', 'Achrafieh', 'الأشرفية', [35.513, 33.877, 35.535, 33.893], '#0E7490'],
            ['mar-mikhael', 'Mar Mikhael & Gemmayzeh', 'مار مخايل والجميزة', [35.513, 33.893, 35.535, 33.905], '#7C3AED'],
            ['badaro', 'Badaro & Furn el Chebbak', 'بدارو وفرن الشباك', [35.500, 33.862, 35.520, 33.877], '#BE185D'],
        ];

        foreach ($zones as [$slug, $en, $ar, [$w, $s, $e, $n], $color]) {
            Zone::updateOrCreate(['slug' => $slug], [
                'name' => ['en' => $en, 'ar' => $ar],
                'city' => 'Beirut',
                'polygon' => ['type' => 'Polygon', 'coordinates' => [[[$w, $s], [$e, $s], [$e, $n], [$w, $n], [$w, $s]]]],
                'color' => $color,
                'base_fee' => 1.00,
                'per_km_fee' => 0.40,
                'min_fee' => 1.50,
                'max_fee' => 5.00,
                'night_surcharge' => 0.50,
                'night_starts_at' => '22:00:00',
                'night_ends_at' => '06:00:00',
                'weather_surcharge' => 0.75,
                'driver_cash_limit' => 100,
            ]);
        }
    }

    protected function settings(): void
    {
        if (! ExchangeRate::exists()) {
            ExchangeRate::create(['base' => 'USD', 'quote' => 'LBP', 'rate' => 89500, 'effective_at' => now()->subMinute()]);
        }

        // Revenue features that exist in the data model but are off at launch
        $flags = [
            'commission' => 'Per-order commission on top of or instead of subscriptions',
            'featured_listings' => 'Paid featured listings and banners',
            'customer_membership' => 'Customer membership with free delivery',
            'catering' => 'Catering and event orders',
            'meal_plans' => 'Weekly meal plans',
            'card_payments' => 'Card gateway at checkout',
            'whish_payments' => 'Whish Pay at checkout',
            'multi_kitchen_cart' => 'Several kitchens in one cart',
            'referrals' => 'Referral credit for customers and cooks',
            'whatsapp_updates' => 'Order updates over WhatsApp',
        ];

        foreach ($flags as $key => $description) {
            FeatureFlag::firstOrCreate(['key' => $key], ['description' => $description, 'enabled' => false]);
        }
    }

    protected function content(): void
    {
        // Draft texts; outside production they are published so every link works while building.
        // In production staff publish each page after legal review. Edited pages are never overwritten.
        foreach (require __DIR__.'/data/pages.php' as $slug => $content) {
            $page = Page::firstOrNew(['slug' => $slug]);

            if ($page->exists && ! str_contains((string) $page->getTranslation('body', 'en', false), 'To be provided by legal counsel')) {
                continue;
            }

            $page->fill($content + ['is_published' => ! app()->isProduction()])->save();
        }

        if (! Faq::exists()) {
            Faq::create(['audience' => 'customer', 'sort' => 1,
                'question' => ['en' => 'Who cooks my food?', 'ar' => 'من يطبخ طعامي؟'],
                'answer' => ['en' => 'Verified home cooks in your area. Every kitchen page shows the cook\'s story, ratings and trust badges.', 'ar' => 'طبّاخون موثّقون من منطقتك. تعرض صفحة كل مطبخ قصة الطبّاخ والتقييمات وشارات الثقة.']]);
            Faq::create(['audience' => 'customer', 'sort' => 2,
                'question' => ['en' => 'Can I cancel my order?', 'ar' => 'هل يمكنني إلغاء طلبي؟'],
                'answer' => ['en' => 'Yes, for free until the kitchen accepts it. After that, contact support from the order page.', 'ar' => 'نعم، مجاناً حتى يقبله المطبخ. بعدها تواصل مع الدعم من صفحة الطلب.']]);
            Faq::create(['audience' => 'kitchen', 'sort' => 1,
                'question' => ['en' => 'How do I get paid?', 'ar' => 'كيف أستلم أرباحي؟'],
                'answer' => ['en' => 'Every week by Whish or bank transfer, with a downloadable statement.', 'ar' => 'أسبوعياً عبر ويش أو تحويل مصرفي، مع كشف حساب قابل للتحميل.']]);
        }
    }
}
