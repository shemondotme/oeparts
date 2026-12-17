<?php

namespace Tests\Feature;

use App\Enums\CustomInvoiceStatus;
use App\Enums\InvoiceDocumentType;
use App\Enums\InvoicePaymentMethod;
use App\Enums\OrderStatus;
use App\Enums\PaymentLinkStatus;
use App\Enums\PaymentStatus;
use App\Enums\SettingType;
use App\Filament\Resources\CustomInvoiceResource\Pages\ViewCustomInvoice;
use App\Filament\Resources\OrderResource\Pages\ViewOrder;
use App\Filament\Resources\PaymentLinkResource\Pages\ListPaymentLinks;
use App\Mail\PaymentLinkMail;
use App\Models\Admin;
use App\Models\CustomInvoice;
use App\Models\Order;
use App\Models\PaymentLink;
use App\Models\Setting;
use App\Services\Payments\PaymentLinkService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The admin side of payment links: the "Payment Links" list (create a stand-alone link, copy, email, cancel), the
 * "Send / Copy payment link" actions on an order and on an invoice, and who may use them.
 */
class PaymentLinkAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Cache::flush();
        $this->seed(RolesSeeder::class);

        foreach (['paysera_client_id' => 'test_client_id', 'paysera_client_secret' => 'test_client_secret'] as $key => $value) {
            Setting::updateOrCreate(['group' => 'payment', 'key' => $key], ['value' => $value, 'type' => SettingType::String]);
        }

        $this->actingAs(Admin::factory()->create()->assignRole('super_admin'), 'admin');
    }

    private function service(): PaymentLinkService
    {
        return app(PaymentLinkService::class);
    }

    private function order(array $overrides = []): Order
    {
        return Order::factory()->create(array_merge([
            'user_id' => null, 'guest_email' => 'buyer@example.com', 'grand_total' => 125.00,
            'payment_method' => 'paysera', 'payment_status' => PaymentStatus::Pending, 'status' => OrderStatus::Pending, 'locale' => 'en',
        ], $overrides));
    }

    // ---- the list ---------------------------------------------------------------------------

    #[Test]
    public function the_list_shows_links_and_a_stand_alone_one_is_created_from_it(): void
    {
        $existing = $this->service()->issueStandalone('10', 'EUR', 'Old deposit');

        Livewire::test(ListPaymentLinks::class)
            ->assertSuccessful()
            ->loadTable()
            ->assertCanSeeTableRecords([$existing])
            ->callAction('createLink', data: ['amount' => '75.50', 'currency' => 'EUR', 'description' => 'Deposit for part A-1', 'payer_email' => 'client@example.com', 'locale' => 'de'])
            ->assertNotified();

        $created = PaymentLink::where('description', 'Deposit for part A-1')->firstOrFail();
        $this->assertSame('75.50', (string) $created->amount);
        $this->assertSame('de', $created->locale);
        $this->assertNull($created->payable_type);
        $this->assertSame(PaymentLinkStatus::Active, $created->status);
    }

    #[Test]
    public function a_link_can_be_emailed_and_cancelled_from_the_list(): void
    {
        $link = $this->service()->issueStandalone('50', 'EUR', 'Deposit', 'client@example.com');

        Livewire::test(ListPaymentLinks::class)
            ->callTableAction('send', $link, data: ['email' => 'client@example.com', 'message' => 'Hello'])
            ->assertNotified('Payment link sent');

        Mail::assertSent(PaymentLinkMail::class, fn (PaymentLinkMail $m): bool => $m->hasTo('client@example.com'));
        $this->assertSame(1, $link->fresh()->sent_count);

        Livewire::test(ListPaymentLinks::class)
            ->callTableAction('cancel', $link)
            ->assertNotified('Payment link cancelled');

        $this->assertSame(PaymentLinkStatus::Cancelled, $link->fresh()->status);

        Livewire::test(ListPaymentLinks::class)->assertTableActionHidden('send', $link);
    }

    #[Test]
    public function only_admins_who_may_edit_payments_can_create_links_and_nobody_can_delete_one(): void
    {
        $link = $this->service()->issueStandalone('50', 'EUR');

        // Act as each admin in turn: the app's super-admin gate looks at the logged-in user.
        $viewer = Admin::factory()->create();
        $viewer->givePermissionTo('view payments');
        $this->actingAs($viewer, 'admin');
        $this->assertTrue($viewer->can('viewAny', PaymentLink::class));
        $this->assertFalse($viewer->can('create', PaymentLink::class));
        $this->assertFalse($viewer->can('update', $link));

        $editor = Admin::factory()->create();
        $editor->givePermissionTo('view payments', 'edit payments');
        $this->actingAs($editor, 'admin');
        $this->assertTrue($editor->can('create', PaymentLink::class));
        $this->assertTrue($editor->can('update', $link));
        $this->assertFalse($editor->can('delete', $link));

        $nobody = Admin::factory()->create();
        $this->actingAs($nobody, 'admin');
        $this->assertFalse($nobody->can('viewAny', PaymentLink::class));
    }

    // ---- an order ---------------------------------------------------------------------------

    #[Test]
    public function an_admin_can_email_an_orders_payment_link_and_the_order_gets_a_note(): void
    {
        $order = $this->order();

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('sendPaymentLink', data: ['email' => 'buyer@example.com', 'message' => 'Here you go'])
            ->assertNotified('Payment link sent');

        Mail::assertSent(PaymentLinkMail::class, fn (PaymentLinkMail $m): bool => $m->hasTo('buyer@example.com') && (string) $m->link->payable_id === (string) $order->id);
        $this->assertDatabaseHas('order_notes', ['order_id' => $order->id]);
        $this->assertSame(1, PaymentLink::where('payable_type', 'order')->where('payable_id', $order->id)->count());
    }

    #[Test]
    public function the_order_actions_are_hidden_for_a_paid_order_and_without_a_reachable_provider(): void
    {
        $paid = $this->order(['payment_status' => PaymentStatus::Paid]);

        Livewire::test(ViewOrder::class, ['record' => $paid->getRouteKey()])
            ->assertActionHidden('sendPaymentLink')
            ->assertActionHidden('copyPaymentLink');

        Setting::updateOrCreate(['group' => 'payment', 'key' => 'paysera_client_secret'], ['value' => '', 'type' => SettingType::String]);
        Cache::flush();
        $open = $this->order();

        Livewire::test(ViewOrder::class, ['record' => $open->getRouteKey()])
            ->assertActionHidden('sendPaymentLink');
    }

    #[Test]
    public function copying_an_orders_link_issues_it_once(): void
    {
        $order = $this->order();

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('copyPaymentLink')
            ->callAction('copyPaymentLink');

        $this->assertSame(1, PaymentLink::where('payable_id', $order->id)->count());
    }

    // ---- an invoice -------------------------------------------------------------------------

    #[Test]
    public function an_invoice_set_to_online_payment_can_copy_its_link(): void
    {
        $invoice = CustomInvoice::create([
            'document_type' => InvoiceDocumentType::Invoice, 'invoice_number' => 'INV-AD-1', 'status' => CustomInvoiceStatus::Sent,
            'client_name' => 'Tomoko Spivey', 'client_email' => 'tomoko@example.com',
            'client_address_line1' => '2-2-24 Ogami', 'client_city' => 'Hiratsuka', 'client_country_code' => 'JP',
            'currency' => 'EUR', 'issue_date' => now()->toDateString(), 'due_date' => now()->addDays(14)->toDateString(),
            'items' => [['description' => 'Parts kit', 'quantity' => 1, 'unit_price' => 100]], 'vat_rate' => 0,
            'payment_method' => InvoicePaymentMethod::PaymentLink, 'language' => 'en',
        ]);

        Livewire::test(ViewCustomInvoice::class, ['record' => $invoice->getRouteKey()])
            ->assertActionVisible('copyPayLink')
            ->callAction('copyPayLink')
            ->assertNotified('Payment link copied');

        $this->assertSame('100.00', (string) PaymentLink::where('payable_type', 'custom_invoice')->firstOrFail()->amount);

        $invoice->update(['payment_method' => InvoicePaymentMethod::BankTransfer]);

        Livewire::test(ViewCustomInvoice::class, ['record' => $invoice->getRouteKey()])->assertActionHidden('copyPayLink');
    }
}
