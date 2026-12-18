<?php

namespace Database\Seeders;

use App\Enums\MenuLocation;
use App\Enums\PaymentMethod;
use App\Models\Menu;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ShippingZone;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * The records the admin Playwright suite edits, found by name rather than by id: a fresh `migrate:fresh --seed`
 * (CI) has no orders, one shipping zone and no menus, so specs that opened /admin/orders/12 or /shipping-zones/3
 * only worked on a developer's long-lived database. Safe to run again: every record is matched on its marker.
 *
 *   php artisan db:seed --class=E2eFixturesSeeder
 */
class E2eFixturesSeeder extends Seeder
{
    public const CUSTOMER_EMAIL = 'e2e-customer@oeparts.test';

    /** E2E-ORDER-1 change status, E2E-ORDER-2 order items, E2E-ORDER-3 confirm payment. */
    public const ORDERS = ['E2E-ORDER-1', 'E2E-ORDER-2', 'E2E-ORDER-3'];

    public const ZONE = 'Playwright Zone';

    public const MENU = 'Playwright Menu';

    public function run(): void
    {
        $customer = User::query()->firstOrCreate(
            ['email' => self::CUSTOMER_EMAIL],
            ['name' => 'Playwright Customer', 'password' => Hash::make('e2e-customer-password'), 'email_verified_at' => now()],
        );

        $productId = Product::query()->orderBy('id')->value('id');

        foreach (self::ORDERS as $number) {
            if (Order::query()->where('order_number', $number)->exists()) {
                continue;
            }

            $order = Order::factory()->create([
                'order_number' => $number,
                'user_id' => $customer->id,
                'payment_method' => PaymentMethod::BankTransfer,
            ]);

            OrderItem::factory()->create(array_filter([
                'order_id' => $order->id,
                'product_id' => $productId,
                'oem_number_snapshot' => $number.'-ITEM',
                'quantity' => 1,
                'unit_price' => '150.00',
                'total_price' => '150.00',
            ], fn ($value) => $value !== null));
        }

        // A zone with no countries yet: the "Add All EU/EEA Countries" spec empties it before each run.
        ShippingZone::query()->firstOrCreate(['name' => self::ZONE], ['is_active' => true, 'sort_order' => 90]);

        Menu::query()->firstOrCreate(['name' => self::MENU], ['location' => MenuLocation::Footer, 'lang' => 'en', 'is_active' => true]);

        // crud-edit.spec.js renames (and reverts) the lowest menu it is given; the menu above is kept out of its reach.
        Menu::query()->firstOrCreate(['name' => 'Playwright Editable Menu'], ['location' => MenuLocation::Header, 'lang' => 'en', 'is_active' => true]);
    }
}
