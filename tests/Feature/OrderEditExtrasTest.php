<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\OrderResource\Pages\EditOrder;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\OrderResource\RelationManagers\OrderItemsRelationManager;
use App\Filament\Resources\OrderResource\RelationManagers\OrderShipmentsRelationManager;
use App\Filament\Resources\OrderResource\RelationManagers\PaymentRelationManager;
use App\Jobs\SendOrderDetailsChangedEmail;
use App\Jobs\SendTrackingUpdateEmail;
use App\Mail\OrderDetailsChanged;
use App\Mail\OrderShipped;
use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\Carrier;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShippingMethod;
use App\Services\OrderService;
use App\Services\ViesResult;
use App\Services\ViesService;
use Database\Seeders\RolesSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Placed date, coupon usage, "details changed" email, split permissions, parcels, bulk actions and the VIES check.
 */
class OrderEditExtrasTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesSeeder::class);
        $this->admin = Admin::factory()->create()->assignRole('super_admin');
        $this->actingAs($this->admin, 'admin');
    }

    private function order(array $attributes = [], int $qty = 3): Order
    {
        $order = Order::factory()->create($attributes + [
            'status' => OrderStatus::Processing,
            'subtotal' => '100.00', 'discount_amount' => '0.00', 'shipping_cost' => '10.00',
            'vat_amount' => '23.10', 'grand_total' => '133.10',
            'urgent_processing_fee' => '0.00', 'handling_fee' => '0.00', 'vat_exempt' => false,
            'shipping_country_code' => 'LT',
            'shipping_method_id' => ShippingMethod::factory()->create()->id,
        ]);
        $order->items()->create([
            'product_id' => Product::factory()->create()->id, 'oem_number_snapshot' => 'OEM-A', 'manufacturer_snapshot' => 'VAG',
            'condition_snapshot' => 'new', 'quantity' => $qty, 'unit_price' => '10.00', 'total_price' => (string) (10 * $qty),
        ]);

        return $order;
    }

    private function carrier(): Carrier
    {
        return Carrier::create(['name' => 'DHL', 'tracking_url' => 'https://track.example/{tracking_number}', 'is_active' => true, 'sort_order' => 1]);
    }

    private function limitedAdmin(array $permissions): Admin
    {
        $admin = Admin::factory()->create();
        $admin->givePermissionTo($permissions);
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    /** Fill and submit the "Add parcel" form; $rows is [[order_item_id, quantity], …]. */
    private function addParcel(Order $order, array $rows, array $data)
    {
        $component = Livewire::test(OrderShipmentsRelationManager::class, ['ownerRecord' => $order, 'pageClass' => EditOrder::class])
            ->mountTableAction('create');

        $firstKey = array_key_first($component->get('mountedActions.0.data.parcel_items'));
        $items = [];
        foreach ($rows as $i => [$itemId, $qty]) {
            $items[$i === 0 ? $firstKey : 'row-'.$i] = ['order_item_id' => $itemId, 'quantity' => $qty];
        }

        return $component->setTableActionData($data + ['parcel_items' => $items])->callMountedTableAction();
    }

    // ── placed date ────────────────────────────────────────────────────────────

    #[Test]
    public function the_placed_date_can_be_corrected_and_is_logged(): void
    {
        $order = $this->order(['created_at' => '2026-01-05 10:00:00']);

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->fillForm(['created_at' => '2026-01-02 08:30:00'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('2026-01-02 08:30:00', $order->fresh()->created_at->format('Y-m-d H:i:s'));
        $this->assertTrue(ActivityLog::where('model_id', $order->id)->where('action', 'order_updated')->get()
            ->contains(fn ($l) => array_key_exists('created_at', $l->new_values ?? [])));
    }

    // ── coupon usage ───────────────────────────────────────────────────────────

    #[Test]
    public function changing_the_coupon_moves_the_usage_record(): void
    {
        $a = Coupon::factory()->create(['created_by' => $this->admin->id]);
        $b = Coupon::factory()->create(['created_by' => $this->admin->id]);
        $order = $this->order(['coupon_id' => $a->id]);
        CouponUsage::create(['coupon_id' => $a->id, 'user_id' => $order->user_id, 'order_id' => $order->id, 'used_at' => now()]);

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->fillForm(['coupon_id' => $b->id])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($b->id, $order->fresh()->coupon_id);
        $this->assertDatabaseMissing('coupon_usages', ['order_id' => $order->id, 'coupon_id' => $a->id]);
        $this->assertDatabaseHas('coupon_usages', ['order_id' => $order->id, 'coupon_id' => $b->id]);
    }

    #[Test]
    public function removing_the_coupon_drops_the_usage_record(): void
    {
        $a = Coupon::factory()->create(['created_by' => $this->admin->id]);
        $order = $this->order(['coupon_id' => $a->id]);
        CouponUsage::create(['coupon_id' => $a->id, 'user_id' => $order->user_id, 'order_id' => $order->id, 'used_at' => now()]);

        $order->update(['coupon_id' => null]);
        app(OrderService::class)->syncCouponUsage($order);

        $this->assertDatabaseCount('coupon_usages', 0);
    }

    // ── details changed email ──────────────────────────────────────────────────

    #[Test]
    public function the_customer_is_emailed_when_the_address_changed_and_the_toggle_is_on(): void
    {
        Queue::fake();
        $order = $this->order(['shipping_city' => 'Vilnius', 'guest_email' => 'buyer@example.test', 'user_id' => null]);

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->fillForm(['shipping_city' => 'Kaunas', 'notify_details_changed' => true])
            ->call('save');

        Queue::assertPushed(SendOrderDetailsChangedEmail::class, 1);
    }

    #[Test]
    public function no_email_without_the_toggle_or_without_a_real_change(): void
    {
        Queue::fake();
        $order = $this->order(['shipping_city' => 'Vilnius', 'guest_email' => 'buyer@example.test', 'user_id' => null]);

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->fillForm(['shipping_city' => 'Kaunas', 'notify_details_changed' => false])
            ->call('save');

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->fillForm(['notify_details_changed' => true])
            ->call('save');

        Queue::assertNotPushed(SendOrderDetailsChangedEmail::class);
    }

    #[Test]
    public function the_details_email_shows_the_new_address_in_every_language(): void
    {
        $order = $this->order(['shipping_city' => 'Kaunas', 'shipping_address_line1' => 'Main 1']);

        foreach (['en', 'de', 'es', 'fr', 'lt'] as $locale) {
            $mail = new OrderDetailsChanged($order, $locale);
            $html = $mail->render();
            $this->assertStringContainsString('Kaunas', $html, $locale);
            $this->assertStringNotContainsString('emails.order_details_changed', $html, $locale);
            $this->assertStringNotContainsString('emails.order_details_changed', $mail->envelope()->subject, $locale);
        }
    }

    // ── split permissions ──────────────────────────────────────────────────────

    #[Test]
    public function an_editor_without_the_special_permissions_cannot_touch_status_amounts_or_deletion(): void
    {
        $order = $this->order(['created_at' => '2026-01-05 10:00:00']);
        $this->limitedAdmin(['view orders', 'edit orders']);

        $this->assertFalse(OrderResource::adminCan('change order status'));
        $this->assertFalse(OrderResource::adminCan('edit order amounts'));
        $this->assertFalse(OrderResource::canDelete($order));

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->assertActionHidden('changeStatus')
            ->assertActionHidden('recalculateTotals')
            ->fillForm(['shipping_city' => 'Kaunas', 'grand_total' => '1.00', 'created_at' => '2020-01-01 00:00:00', 'status' => OrderStatus::Cancelled->value])
            ->call('save');

        $fresh = $order->fresh();
        $this->assertSame('Kaunas', $fresh->shipping_city, 'plain fields remain editable');
        $this->assertSame('133.10', $fresh->grand_total);
        $this->assertSame('2026-01-05', $fresh->created_at->format('Y-m-d'));
        $this->assertSame(OrderStatus::Processing, $fresh->status);
    }

    #[Test]
    public function item_and_payment_actions_follow_their_own_permissions(): void
    {
        $order = $this->order();
        $this->limitedAdmin(['view orders', 'edit orders']);

        Livewire::test(OrderItemsRelationManager::class, ['ownerRecord' => $order, 'pageClass' => EditOrder::class])
            ->assertTableActionHidden('create');
        Livewire::test(PaymentRelationManager::class, ['ownerRecord' => $order, 'pageClass' => EditOrder::class])
            ->assertTableActionHidden('create');

        $this->limitedAdmin(['view orders', 'edit orders', 'edit order amounts', 'view payments', 'edit payments']);

        Livewire::test(OrderItemsRelationManager::class, ['ownerRecord' => $order, 'pageClass' => EditOrder::class])
            ->assertTableActionVisible('create');
        Livewire::test(PaymentRelationManager::class, ['ownerRecord' => $order, 'pageClass' => EditOrder::class])
            ->assertTableActionVisible('create');
    }

    #[Test]
    public function the_new_permissions_are_granted_to_everyone_who_could_edit_orders(): void
    {
        foreach (['manager', 'admin'] as $role) {
            $r = Role::findByName($role, 'admin');
            foreach (['change order status', 'edit order amounts', 'delete orders'] as $p) {
                $this->assertTrue($r->hasPermissionTo($p), "{$role} lacks {$p}");
            }
        }
    }

    // ── parcels ────────────────────────────────────────────────────────────────

    #[Test]
    public function an_order_can_leave_in_several_parcels_and_never_over_ships(): void
    {
        $order = $this->order(qty: 3);
        $item = $order->items()->first();
        $carrier = $this->carrier();
        $service = app(OrderService::class);

        $first = $service->createShipment($order, ['carrier_id' => $carrier->id, 'tracking_number' => 'T-1'], [$item->id => 2]);
        $this->assertSame(2, $item->fresh()->shippedQuantity());
        $this->assertSame('T-1', $order->fresh()->tracking_number, 'the first parcel fills the order tracking');

        $service->createShipment($order, ['carrier_id' => $carrier->id, 'tracking_number' => 'T-2'], [$item->id => 1]);
        $this->assertSame('T-1', $order->fresh()->tracking_number, 'later parcels leave it alone');
        $this->assertSame(3, $item->fresh()->shippedQuantity());

        $this->expectException(\InvalidArgumentException::class);
        $service->createShipment($order, ['tracking_number' => 'T-3'], [$item->id => 1]);
    }

    #[Test]
    public function a_line_of_another_order_cannot_go_in_the_parcel(): void
    {
        $order = $this->order();
        $other = $this->order();

        $this->expectException(\InvalidArgumentException::class);
        app(OrderService::class)->createShipment($order, [], [$other->items()->first()->id => 1]);
    }

    #[Test]
    public function the_parcels_tab_creates_a_parcel_emails_it_and_can_mark_the_order_shipped(): void
    {
        Queue::fake();
        $order = $this->order(['guest_email' => 'buyer@example.test', 'user_id' => null], qty: 2);
        $item = $order->items()->first();
        $carrier = $this->carrier();

        $this->addParcel($order, [[$item->id, 2]], [
            'carrier_id' => $carrier->id,
            'tracking_number' => 'ABC123',
            'email_tracking' => true,
            'mark_shipped' => true,
        ])->assertHasNoTableActionErrors();

        $shipment = $order->shipments()->first();
        $this->assertNotNull($shipment);
        $this->assertNotNull($shipment->tracking_emailed_at);
        Queue::assertPushed(SendTrackingUpdateEmail::class, fn ($job) => $job->shipment?->is($shipment));
        $this->assertSame(OrderStatus::Shipped, $order->fresh()->status);
    }

    #[Test]
    public function asking_for_more_than_is_left_saves_nothing(): void
    {
        $order = $this->order(qty: 1);
        $item = $order->items()->first();

        $this->addParcel($order, [[$item->id, 1], [$item->id, 1]], ['email_tracking' => false, 'mark_shipped' => false]);

        $this->assertSame(0, $order->shipments()->count());
    }

    #[Test]
    public function the_shipped_email_shows_the_parcel_when_given_one_and_the_whole_order_otherwise(): void
    {
        $order = $this->order(qty: 3);
        $order->items()->create([
            'product_id' => Product::factory()->create()->id, 'oem_number_snapshot' => 'OEM-B', 'manufacturer_snapshot' => 'VAG',
            'condition_snapshot' => 'new', 'quantity' => 1, 'unit_price' => '5.00', 'total_price' => '5.00',
        ]);
        $a = $order->items()->where('oem_number_snapshot', 'OEM-A')->first();
        $carrier = $this->carrier();
        $order->forceFill(['tracking_number' => 'ORDER-LEVEL'])->save();

        $shipment = app(OrderService::class)->createShipment($order, ['carrier_id' => $carrier->id, 'tracking_number' => 'PARCEL-9'], [$a->id => 1]);

        $whole = (new OrderShipped($order->fresh(), 'en'))->render();
        $this->assertStringContainsString('ORDER-LEVEL', $whole);
        $this->assertStringContainsString('OEM-B', $whole);

        $parcel = (new OrderShipped($order->fresh(), 'en', $shipment->fresh()))->render();
        $this->assertStringContainsString('PARCEL-9', $parcel);
        $this->assertStringContainsString('https://track.example/PARCEL-9', $parcel);
        $this->assertStringContainsString('OEM-A', $parcel);
        $this->assertStringNotContainsString('OEM-B', $parcel);
        $this->assertStringNotContainsString('ORDER-LEVEL', $parcel);
    }

    // ── bulk actions ───────────────────────────────────────────────────────────

    #[Test]
    public function the_list_can_move_many_orders_to_any_status(): void
    {
        Queue::fake();
        $a = $this->order(['status' => OrderStatus::Delivered]);
        $b = $this->order(['status' => OrderStatus::Pending]);

        Livewire::test(ListOrders::class)
            ->callTableBulkAction('changeStatusAny', [$a, $b], ['new_status' => OrderStatus::Processing->value, 'note' => 'Re-opened', 'notify_customer' => false, 'run_side_effects' => true]);

        $this->assertSame(OrderStatus::Processing, $a->fresh()->status);
        $this->assertSame(OrderStatus::Processing, $b->fresh()->status);
        $this->assertDatabaseHas('order_status_history', ['order_id' => $a->id, 'new_status' => 'processing']);
    }

    #[Test]
    public function bulk_cancel_skips_already_cancelled_orders_and_needs_its_permission(): void
    {
        Queue::fake();
        $live = $this->order();
        $gone = $this->order(['status' => OrderStatus::Cancelled]);

        Livewire::test(ListOrders::class)
            ->callTableBulkAction('cancelOrders', [$live, $gone], ['note' => 'Supplier out of stock', 'notify_customer' => false]);

        $this->assertSame(OrderStatus::Cancelled, $live->fresh()->status);
        $this->assertSame(0, $gone->statusHistory()->count(), 'an already cancelled order is skipped');

        $this->limitedAdmin(['view orders', 'edit orders']);
        Livewire::test(ListOrders::class)->assertTableBulkActionHidden('cancelOrders');
    }

    #[Test]
    public function bulk_tracking_emails_go_only_to_orders_with_a_tracking_number(): void
    {
        Queue::fake();
        $with = $this->order(['tracking_number' => 'T-1', 'guest_email' => 'a@example.test', 'user_id' => null]);
        $without = $this->order(['tracking_number' => null, 'guest_email' => 'b@example.test', 'user_id' => null]);

        Livewire::test(ListOrders::class)->callTableBulkAction('sendTrackingBulk', [$with, $without]);

        Queue::assertPushed(SendTrackingUpdateEmail::class, 1);
        Queue::assertPushed(SendTrackingUpdateEmail::class, fn ($job) => $job->order->is($with));
    }

    #[Test]
    public function invoices_download_as_one_zip_and_get_their_numbers(): void
    {
        $a = $this->order(['invoice_number' => null]);
        $b = $this->order(['invoice_number' => null]);

        Livewire::test(ListOrders::class)
            ->callTableBulkAction('downloadInvoices', [$a, $b])
            ->assertFileDownloaded();

        $this->assertNotNull($a->fresh()->invoice_number);
        $this->assertNotNull($b->fresh()->invoice_number);
    }

    // ── VIES ───────────────────────────────────────────────────────────────────

    #[Test]
    public function the_vies_button_fills_the_company_name_for_a_valid_number(): void
    {
        $this->mock(ViesService::class)
            ->shouldReceive('validate')->once()->with('DE', 'DE123456789')
            ->andReturn(new ViesResult(true, null, 'DE', '123456789', 'AutoParts GmbH', 'Berlin'));
        $order = $this->order(['company_name' => null, 'vat_number' => 'DE123456789']);

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->callAction(TestAction::make('checkVies')->schemaComponent('vat_number', schema: 'form'))
            ->assertNotified('VAT number is valid')
            ->assertFormSet(['company_name' => 'AutoParts GmbH']);
    }
}
