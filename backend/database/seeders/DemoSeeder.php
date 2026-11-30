<?php

namespace Database\Seeders;

use App\Enums\CompanyRole;
use App\Enums\CompanyStatus;
use App\Enums\CompanyType;
use App\Enums\DriverStatus;
use App\Enums\KitchenStatus;
use App\Enums\KycStatus;
use App\Models\Allergen;
use App\Models\Badge;
use App\Models\Category;
use App\Models\Company;
use App\Models\Cuisine;
use App\Models\DietaryTag;
use App\Models\Driver;
use App\Models\Kitchen;
use App\Models\Plan;
use App\Models\PriceList;
use App\Models\User;
use App\Models\Zone;
use App\Services\Billing\SubscriptionService;
use Illuminate\Database\Seeder;

/**
 * Sample marketplace for local development and demos. Never run in production.
 * Phones use +96170000xxx; with OTP_DRIVER=log and APP_ENV=local the code is OTP_DEV_FIXED_CODE.
 */
class DemoSeeder extends Seeder
{
    public function run(SubscriptionService $subscriptions): void
    {
        if (app()->isProduction()) {
            return;
        }

        $cat = Category::pluck('id', 'slug');
        $allergen = Allergen::pluck('id', 'slug');
        $tag = DietaryTag::pluck('id', 'slug');
        $starter = Plan::where('slug', 'kitchen-pro')->first();

        $kitchens = [
            [
                'phone' => '+96170000101', 'owner' => 'Hala Haddad',
                'name' => ['ar' => 'مطبخ أم علي', 'en' => 'Um Ali\'s Kitchen'],
                'story' => ['ar' => 'أطبخ لعائلتي منذ ثلاثين سنة، واليوم أطبخ لعائلتكم. وصفات جدتي من الجنوب.', 'en' => 'I have cooked for my family for thirty years; now I cook for yours. My grandmother\'s recipes from the South.'],
                'area' => 'Hamra', 'lat' => 33.8966, 'lng' => 35.4823, 'zone' => 'ras-beirut',
                'dishes' => [
                    ['main-dishes', 'ملوخية بالدجاج', 'Mloukhieh with chicken', 9.5, 2, true, ['gluten']],
                    ['main-dishes', 'كبة بالصينية', 'Kibbeh bil sayniyeh', 12, 4, true, ['gluten', 'nuts']],
                    ['main-dishes', 'رز على دجاج', 'Riz a djej', 10, 2, false, ['nuts']],
                    ['appetizers', 'ورق عنب بالزيت', 'Warak enab', 7, 2, false, []],
                    ['desserts', 'صفوف', 'Sfouf', 4, 6, false, ['gluten', 'sesame']],
                ],
            ],
            [
                'phone' => '+96170000102', 'owner' => 'Maral Kassabian',
                'name' => ['ar' => 'مطبخ مارال الأرمني', 'en' => 'Maral\'s Armenian Kitchen'],
                'story' => ['ar' => 'مانتي وسوجوق وبسطرما من بيت أرمني في برج حمود.', 'en' => 'Manti, soujouk and basterma from an Armenian home in Bourj Hammoud.'],
                'area' => 'Achrafieh', 'lat' => 33.8869, 'lng' => 35.5221, 'zone' => 'achrafieh',
                'dishes' => [
                    ['main-dishes', 'مانتي', 'Manti', 11, 2, true, ['gluten', 'dairy']],
                    ['main-dishes', 'سوجوق بالبندورة', 'Soujouk with tomato', 8, 2, false, []],
                    ['pastries', 'لحم بعجين أرمني', 'Armenian lahm bi ajeen', 6, 3, false, ['gluten']],
                    ['mouneh', 'مكدوس (كيلو)', 'Makdous (1 kg)', 14, 8, false, ['nuts']],
                ],
            ],
            [
                'phone' => '+96170000103', 'owner' => 'Rima Saleh',
                'name' => ['ar' => 'صحتين من ريما', 'en' => 'Sahtein by Rima'],
                'story' => ['ar' => 'أكل صحي وخفيف بطعمة البيت، للمكاتب والعائلات.', 'en' => 'Light, healthy food that tastes like home, for offices and families.'],
                'area' => 'Mar Mikhael', 'lat' => 33.8975, 'lng' => 35.5240, 'zone' => 'mar-mikhael',
                'dishes' => [
                    ['healthy', 'سلطة كينوا بالرمان', 'Quinoa pomegranate salad', 7.5, 1, true, []],
                    ['healthy', 'دجاج مشوي مع خضار', 'Grilled chicken with vegetables', 10, 1, false, []],
                    ['main-dishes', 'مجدرة مع سلطة', 'Mjaddara with salad', 6, 2, false, []],
                    ['kids', 'كفتة صغار مع بطاطا', 'Kids kafta with potatoes', 5.5, 1, false, []],
                ],
            ],
        ];

        foreach ($kitchens as $k) {
            $owner = User::firstOrCreate(['phone' => $k['phone']], ['name' => $k['owner'], 'phone_verified_at' => now()]);
            $owner->assignRole('kitchen_owner');

            if ($owner->ownedKitchen) {
                continue;
            }

            $kitchen = Kitchen::create([
                'owner_id' => $owner->id,
                'zone_id' => Zone::where('slug', $k['zone'])->value('id'),
                'name' => $k['name'],
                'story' => $k['story'],
                'area' => $k['area'],
                'lat' => $k['lat'],
                'lng' => $k['lng'],
                'status' => KitchenStatus::Approved,
                'approved_at' => now(),
                'submitted_at' => now()->subDay(),
                'food_safety_pledge_at' => now()->subDay(),
                'default_prep_minutes' => 40,
                'delivery_radius_km' => 6,
                'min_order' => 8,
            ]);

            foreach (range(0, 6) as $day) {
                $kitchen->hours()->create(['day_of_week' => $day, 'opens_at' => '08:00', 'closes_at' => '23:00', 'is_closed' => false]);
            }

            $kitchen->cuisines()->sync(Cuisine::whereIn('slug', ['lebanese'])->pluck('id'));
            $kitchen->grantBadge(Badge::VERIFIED);
            $subscriptions->start($kitchen, $starter);

            $sections = [];
            foreach ($k['dishes'] as $i => [$category, $ar, $en, $price, $serves, $main, $allergens]) {
                $sections[$category] ??= $kitchen->menuSections()->create([
                    'name' => Category::find($cat[$category])->getTranslations('name'),
                    'sort' => count($sections),
                ]);

                $dish = $kitchen->dishes()->create([
                    'menu_section_id' => $sections[$category]->id,
                    'category_id' => $cat[$category],
                    'name' => ['ar' => $ar, 'en' => $en],
                    'description' => ['ar' => 'مطبوخ اليوم بمكونات طازجة.', 'en' => 'Cooked today with fresh ingredients.'],
                    'price' => $price,
                    'serves' => $serves,
                    'prep_minutes' => 40,
                    'is_main' => $main,
                    'daily_capacity' => 15,
                    'sort' => $i,
                ]);

                $dish->allergens()->sync(collect($allergens)->map(fn ($a) => $allergen[$a]));

                if ($category === 'healthy') {
                    $dish->dietaryTags()->sync([$tag['low-carb']]);
                }

                if ($i === 0) {
                    $size = $dish->options()->create(['name' => ['ar' => 'الحجم', 'en' => 'Size'], 'type' => 'single', 'is_required' => true, 'min_select' => 1, 'max_select' => 1]);
                    $size->values()->create(['name' => ['ar' => 'عادي', 'en' => 'Regular'], 'price' => 0, 'sort' => 0]);
                    $size->values()->create(['name' => ['ar' => 'عائلي', 'en' => 'Family'], 'price' => 6, 'sort' => 1]);

                    $extras = $dish->options()->create(['name' => ['ar' => 'إضافات', 'en' => 'Extras'], 'type' => 'multiple', 'max_select' => 3, 'sort' => 1]);
                    $extras->values()->create(['name' => ['ar' => 'خبز إضافي', 'en' => 'Extra bread'], 'price' => 0.5]);
                    $extras->values()->create(['name' => ['ar' => 'لبن', 'en' => 'Yogurt'], 'price' => 1]);
                }
            }
        }

        // A verified, online driver near Hamra
        $driverUser = User::firstOrCreate(['phone' => '+96170000201'], ['name' => 'Karim Nassar', 'phone_verified_at' => now()]);
        $driverUser->assignRole('driver');

        if (! $driverUser->driver) {
            $driver = Driver::create([
                'user_id' => $driverUser->id,
                'zone_id' => Zone::where('slug', 'ras-beirut')->value('id'),
                'date_of_birth' => '1995-04-12',
                'status' => DriverStatus::Approved,
                'kyc_status' => KycStatus::Passed,
                'approved_at' => now(),
                'code_of_conduct_accepted_at' => now(),
                'last_selfie_check_at' => now(),
                'is_online' => true,
                'lat' => 33.8950,
                'lng' => 35.4850,
                'location_updated_at' => now(),
                'id_expires_at' => now()->addYears(3),
                'licence_expires_at' => now()->addYears(2),
            ]);
            $driver->vehicles()->create(['type' => 'motorcycle', 'make' => 'Honda', 'model' => 'Wave', 'color' => 'Red', 'plate_number' => 'M 123456']);
            $subscriptions->start($driver, Plan::where('slug', 'driver-monthly')->first());
        }

        // A customer with an address in Hamra
        $customer = User::firstOrCreate(['phone' => '+96170000301'], ['name' => 'Nour Khalil', 'phone_verified_at' => now()]);
        $customer->assignRole('customer');

        if (! $customer->addresses()->exists()) {
            $customer->addresses()->create([
                'label' => 'home', 'lat' => 33.8985, 'lng' => 35.4790, 'area' => 'Hamra',
                'building' => 'Bliss Tower', 'floor' => '4', 'apartment' => '12',
                'landmark' => 'Next to the pharmacy', 'is_default' => true,
                'zone_id' => Zone::where('slug', 'ras-beirut')->value('id'),
            ]);
        }

        $this->business();

        // Staff accounts for each admin role (password: password)
        foreach (['operations', 'support', 'finance', 'content', 'kyc_reviewer'] as $role) {
            $staff = User::firstOrCreate(['email' => "{$role}@menbaytak.test"], ['name' => ucfirst(str_replace('_', ' ', $role)), 'password' => 'password']);
            $staff->forceFill(['is_staff' => true])->save();
            $staff->syncRoles([$role]);
        }
    }

    /** A restaurant group buying on credit for two branches, at a contract price list. */
    protected function business(): void
    {
        $kitchen = Kitchen::where('slug', 'um-alis-kitchen')->first();

        $list = PriceList::firstOrCreate(['name' => 'Restaurants — standard'], ['default_discount_percent' => 5]);

        if ($kitchen && ! $list->items()->exists()) {
            foreach ($kitchen->dishes()->take(2)->get() as $dish) {
                $list->items()->create(['dish_id' => $dish->id, 'min_quantity' => 1, 'price' => round((float) $dish->price * 0.9, 2)]);
                $list->items()->create(['dish_id' => $dish->id, 'min_quantity' => 20, 'price' => round((float) $dish->price * 0.8, 2)]);
            }
        }

        $company = Company::firstOrCreate(['name' => 'Beit Beirut Restaurants'], [
            'legal_name' => 'Beit Beirut SAL',
            'type' => CompanyType::Restaurant,
            'tax_number' => '1234567-601',
            'status' => CompanyStatus::Active,
            'price_list_id' => $list->id,
            'credit_limit' => 500,
            'payment_terms_days' => 30,
            'approved_at' => now(),
        ]);

        if (! $company->branches()->exists()) {
            $company->branches()->create(['name' => 'Hamra branch', 'area' => 'Hamra', 'street' => 'Makdessi St', 'lat' => 33.8975, 'lng' => 35.4805, 'contact_name' => 'Rami', 'contact_phone' => '+96170000402']);
            $company->branches()->create(['name' => 'Verdun branch', 'area' => 'Verdun', 'street' => 'Rashid Karami St', 'lat' => 33.8880, 'lng' => 35.4830, 'contact_name' => 'Lina', 'contact_phone' => '+96170000403']);
        }

        // Business buyer (app): +96170000401
        $buyer = User::firstOrCreate(['phone' => '+96170000401'], ['name' => 'Rami Saad', 'phone_verified_at' => now()]);
        $buyer->assignRole('customer');
        $company->memberships()->firstOrCreate(['user_id' => $buyer->id], ['role' => CompanyRole::Owner]);
    }
}
