<?php

namespace Tests\Feature;

use App\Console\Commands\ResolveE2eEditTargets;
use App\Models\Menu;
use App\Models\Order;
use App\Models\ShippingZone;
use Database\Seeders\E2eFixturesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The records the Playwright suite finds by name (tests/e2e/helpers.js recordId) exist after the seeder, once each. */
class E2eFixturesSeederTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_fixtures_are_created_once_and_kept_away_from_the_edit_suite(): void
    {
        $this->seed(E2eFixturesSeeder::class);
        $this->seed(E2eFixturesSeeder::class); // safe to run again

        foreach (E2eFixturesSeeder::ORDERS as $number) {
            $order = Order::query()->where('order_number', $number)->sole();
            $this->assertSame(1, $order->items()->count());
            $this->assertSame(E2eFixturesSeeder::CUSTOMER_EMAIL, $order->user?->email);
        }

        $this->assertSame(1, ShippingZone::query()->where('name', E2eFixturesSeeder::ZONE)->count());
        $this->assertSame(1, Menu::query()->where('name', E2eFixturesSeeder::MENU)->count());

        Artisan::call(ResolveE2eEditTargets::class);
        $ids = json_decode(Artisan::output(), true);
        $this->assertNotSame(Menu::query()->where('name', E2eFixturesSeeder::MENU)->value('id'), $ids['Menu']);
        $this->assertNotSame(ShippingZone::query()->where('name', E2eFixturesSeeder::ZONE)->value('id'), $ids['ShippingZone']);
    }
}
