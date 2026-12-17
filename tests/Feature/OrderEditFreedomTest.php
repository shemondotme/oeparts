<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTransactionStatus;
use App\Filament\Resources\OrderResource\Pages\EditOrder;
use App\Filament\Resources\OrderResource\RelationManagers\OrderItemsRelationManager;
use App\Filament\Resources\OrderResource\RelationManagers\PaymentRelationManager;
use App\Filament\Resources\OrderResource\RelationManagers\RefundRequestRelationManager;
use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ShippingMethod;
use App\Models\User;
use App\Services\OrderService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The order edit page gives the admin full freedom: any status (also going back), any field, items from the catalogue,
 * payments and part refunds — and every change leaves a trace.
 */
class OrderEditFreedomTest extends TestCase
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

    private function orderWithItem(array $attributes = [], bool $inStock = false): array
    {
        $product = Product::factory()->create(['is_in_stock' => $inStock]);
        $order = Order::factory()->create($attributes + [
            'status' => OrderStatus::Processing,
            'subtotal' => '100.00', 'discount_amount' => '0.00', 'shipping_cost' => '10.00',
            'vat_amount' => '23.10', 'grand_total' => '133.10',
            'urgent_processing_fee' => '0.00', 'handling_fee' => '0.00', 'vat_exempt' => false,
            'shipping_country_code' => 'LT',
            'shipping_method_id' => ShippingMethod::factory()->create()->id,
        ]);
        $order->items()->create([
            'product_id' => $product->id, 'oem_number_snapshot' => 'OEM-1', 'manufacturer_snapshot' => 'VAG',
            'condition_snapshot' => 'new', 'quantity' => 2, 'unit_price' => '50.00', 'total_price' => '100.00',
        ]);

        return [$order, $product];
    }

    // ── status ────────────────────────────────────────────────────────────────

    #[Test]
    public function a_cancelled_order_can_be_reopened_and_its_parts_are_reserved_again(): void
    {
        [$order, $product] = $this->orderWithItem(['status' => OrderStatus::Cancelled], inStock: true);

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('changeStatus', ['new_status' => OrderStatus::Processing->value, 'note' => 'Customer paid after all', 'notify_customer' => false, 'run_side_effects' => true])
            ->assertNotified();

        $this->assertSame(OrderStatus::Processing, $order->fresh()->status);
        $this->assertFalse((bool) $product->fresh()->is_in_stock);
        $this->assertDatabaseHas('order_status_history', ['order_id' => $order->id, 'new_status' => 'processing', 'admin_id' => $this->admin->id]);
    }

    #[Test]
    public function a_shipment_can_be_undone_and_the_label_changed_without_follow_ups(): void
    {
        [$order, $product] = $this->orderWithItem(['status' => OrderStatus::Delivered], inStock: false);

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('changeStatus', ['new_status' => OrderStatus::Cancelled->value, 'note' => 'Label only', 'notify_customer' => false, 'run_side_effects' => false]);

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertFalse((bool) $product->fresh()->is_in_stock, 'with the follow-ups off the stock is not touched');
    }

    #[Test]
    public function cancelling_through_the_override_puts_the_parts_back_in_stock(): void
    {
        [$order, $product] = $this->orderWithItem(['status' => OrderStatus::Shipped], inStock: false);

        app(OrderService::class)->overrideStatus($order, OrderStatus::Cancelled, 'Lost in transit', $this->admin->id, notifyCustomer: false);

        $this->assertTrue((bool) $product->fresh()->is_in_stock);
    }

    #[Test]
    public function the_status_can_be_changed_on_the_edit_form_and_is_recorded(): void
    {
        [$order] = $this->orderWithItem(['status' => OrderStatus::Pending]);

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->fillForm(['status' => OrderStatus::Delivered->value])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);
        $this->assertDatabaseHas('order_status_history', ['order_id' => $order->id, 'new_status' => 'delivered']);
    }

    // ── fields, totals, change log ───────────────────────────────────────────────

    #[Test]
    public function changing_the_destination_on_the_edit_form_does_not_wipe_the_totals(): void
    {
        [$order] = $this->orderWithItem();

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->fillForm(['shipping_country_code' => 'DE'])
            ->assertFormSet(['subtotal' => '100.00', 'shipping_cost' => '10.00', 'vat_amount' => '23.10', 'grand_total' => '133.10'])
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $order->fresh();
        $this->assertSame('DE', $fresh->shipping_country_code);
        $this->assertSame('133.10', (string) $fresh->grand_total);
    }

    #[Test]
    public function every_field_edit_is_written_to_the_change_log_with_old_and_new_value(): void
    {
        [$order] = $this->orderWithItem(['shipping_city' => 'Vilnius']);

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->fillForm(['shipping_city' => 'Kaunas', 'urgent_processing_fee' => '5.00'])
            ->call('save');

        $log = ActivityLog::where('model_type', Order::class)->where('model_id', $order->id)->where('action', 'order_updated')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame($this->admin->id, $log->admin_id);
        $this->assertSame('Vilnius', $log->old_values['shipping_city']);
        $this->assertSame('Kaunas', $log->new_values['shipping_city']);
        $this->assertArrayHasKey('urgent_processing_fee', $log->new_values);
    }

    #[Test]
    public function an_invoice_number_that_is_already_used_is_refused_with_a_message(): void
    {
        Order::factory()->create(['invoice_number' => 'INV-100']);
        [$order] = $this->orderWithItem();

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->fillForm(['invoice_number' => 'INV-100'])
            ->call('save')
            ->assertHasFormErrors(['invoice_number']);
    }

    #[Test]
    public function the_recalculate_action_fills_the_totals_from_the_items_without_saving(): void
    {
        [$order] = $this->orderWithItem(['subtotal' => '0.00', 'grand_total' => '0.00', 'vat_amount' => '0.00', 'shipping_cost' => '0.00']);

        $page = Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('recalculateTotals');

        $this->assertSame('100.00', $page->get('data.subtotal'));
        $this->assertSame('0.00', (string) $order->fresh()->subtotal, 'nothing is saved until Save changes');
    }

    #[Test]
    public function vat_follows_the_items_when_a_part_is_added(): void
    {
        [$order] = $this->orderWithItem();
        $order->items()->create([
            'oem_number_snapshot' => 'OEM-2', 'manufacturer_snapshot' => 'VAG', 'condition_snapshot' => 'new',
            'quantity' => 1, 'unit_price' => '100.00', 'total_price' => '100.00',
        ]);

        app(OrderService::class)->recalculateTotals($order->fresh(), 'items_vat');

        $fresh = $order->fresh();
        $this->assertSame('200.00', (string) $fresh->subtotal);
        // 21% of (200 + 10 shipping), the rate the order already carried
        $this->assertSame('44.10', (string) $fresh->vat_amount);
        $this->assertSame('254.10', (string) $fresh->grand_total);
    }

    // ── items ────────────────────────────────────────────────────────────────

    #[Test]
    public function a_catalogue_part_can_be_added_to_an_order_in_any_status_and_leaves_stock(): void
    {
        [$order] = $this->orderWithItem(['status' => OrderStatus::Delivered]);
        $part = Product::factory()->create(['is_in_stock' => true, 'price' => '40.00']);

        Livewire::test(OrderItemsRelationManager::class, ['ownerRecord' => $order, 'pageClass' => EditOrder::class])
            ->callTableAction('create', null, [
                'product_id' => $part->id, 'oem_number_snapshot' => 'NEW-1', 'manufacturer_snapshot' => 'BMW',
                'condition_snapshot' => 'new', 'quantity' => 1, 'unit_price' => '40.00', 'adjust_stock' => true,
            ])
            ->assertHasNoTableActionErrors();

        $item = OrderItem::where('oem_number_snapshot', 'NEW-1')->first();
        $this->assertSame($part->id, $item->product_id);
        $this->assertFalse((bool) $part->fresh()->is_in_stock);
        $this->assertSame('140.00', (string) $order->fresh()->subtotal);
    }

    #[Test]
    public function a_custom_line_without_a_catalogue_part_can_be_added(): void
    {
        [$order] = $this->orderWithItem();

        Livewire::test(OrderItemsRelationManager::class, ['ownerRecord' => $order, 'pageClass' => EditOrder::class])
            ->callTableAction('create', null, [
                'oem_number_snapshot' => 'CUSTOM', 'manufacturer_snapshot' => 'Own', 'condition_snapshot' => 'used',
                'quantity' => 3, 'unit_price' => '10.00',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertNull(OrderItem::where('oem_number_snapshot', 'CUSTOM')->first()->product_id);
        $this->assertSame('130.00', (string) $order->fresh()->subtotal);
    }

    #[Test]
    public function removing_a_part_can_put_it_back_in_stock(): void
    {
        [$order, $product] = $this->orderWithItem(inStock: false);
        $item = $order->items()->first();

        Livewire::test(OrderItemsRelationManager::class, ['ownerRecord' => $order, 'pageClass' => EditOrder::class])
            ->callTableAction('delete', $item, ['return_stock' => true]);

        $this->assertTrue((bool) $product->fresh()->is_in_stock);
        $this->assertSame(0, $order->items()->count());
        $this->assertSame('0.00', (string) $order->fresh()->subtotal);
    }

    // ── payments and refunds ────────────────────────────────────────────────────────

    #[Test]
    public function a_payment_can_be_recorded_by_hand_and_a_part_refund_added(): void
    {
        $user = User::factory()->create();
        [$order] = $this->orderWithItem(['user_id' => $user->id]);

        Livewire::test(PaymentRelationManager::class, ['ownerRecord' => $order, 'pageClass' => EditOrder::class])
            ->callTableAction('create', null, ['gateway' => PaymentGateway::BankTransfer->value, 'status' => PaymentTransactionStatus::Captured->value, 'amount' => '50.00', 'transaction_id' => 'BANK-1'])
            ->assertHasNoTableActionErrors();
        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'amount' => '50.00', 'transaction_id' => 'BANK-1']);

        Livewire::test(RefundRequestRelationManager::class, ['ownerRecord' => $order, 'pageClass' => EditOrder::class])
            ->callTableAction('create', null, ['amount_requested' => '12.50', 'status' => 'approved', 'reason' => 'One part was damaged'])
            ->assertHasNoTableActionErrors();
        $this->assertDatabaseHas('refund_requests', ['order_id' => $order->id, 'user_id' => $user->id, 'amount_requested' => '12.50']);
    }

    #[Test]
    public function the_payment_status_can_be_corrected_on_the_edit_form(): void
    {
        [$order] = $this->orderWithItem(['payment_status' => PaymentStatus::Pending]);

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->fillForm(['payment_status' => PaymentStatus::Paid->value])
            ->call('save');

        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
    }

    // ── deleted orders ────────────────────────────────────────────────────────────────

    #[Test]
    public function a_deleted_order_can_be_opened_and_restored(): void
    {
        [$order] = $this->orderWithItem();
        $order->delete();

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->assertSuccessful()
            ->callAction('restore');

        $this->assertNull($order->fresh()->deleted_at);
    }
}
