<?php

namespace Tests\Feature;

use App\Models\Car;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SitemapControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_lists_public_pages_and_active_vehicles_only(): void
    {
        $this->seed(CarSeeder::class);
        $activeCar = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $inactiveCar = Car::query()->where('slug', 'brio-at')->firstOrFail();
        $inactiveCar->update(['is_active' => false]);

        $this->get(route('sitemap'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee(route('home'), false)
            ->assertSee(route('vehicles.show', $activeCar->slug), false)
            ->assertDontSee(route('vehicles.show', $inactiveCar->slug), false)
            ->assertDontSee('/admin')
            ->assertDontSee('/booking/');
    }
}
