<?php

namespace Tests\Feature;

use Database\Seeders\DemoSeeder;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Search matches kitchens and dishes in either language, whatever the letter case. */
class CatalogueSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PlatformSeeder::class, DemoSeeder::class]);
        $this->travelTo(now()->setTime(13, 0));
    }

    protected function search(string $q)
    {
        return $this->getJson('/api/v1/search?'.http_build_query(['q' => $q, 'lat' => 33.8938, 'lng' => 35.5018]))->assertOk();
    }

    public function test_kitchen_names_match_in_any_case_and_language(): void
    {
        foreach (['sahtein', 'SAHTEIN', 'Sahtein', 'صحتين'] as $q) {
            $this->search($q)->assertJsonPath('data.kitchens.0.slug', 'sahtein-by-rima');
        }
    }

    public function test_dishes_match_and_like_wildcards_are_literal(): void
    {
        $this->assertNotEmpty($this->search('KIBBEH')->json('data.dishes'));
        $this->search('%_')->assertJsonCount(0, 'data.kitchens')->assertJsonCount(0, 'data.dishes');
    }
}
