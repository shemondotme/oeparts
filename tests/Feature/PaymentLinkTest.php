<?php

namespace Tests\Feature;

use App\Enums\CustomInvoiceStatus;
use App\Enums\InvoiceDocumentType;
use App\Enums\OrderStatus;
use App\Enums\PaymentLinkStatus;
use App\Enums\PaymentStatus;
use App\Enums\SettingType;
use App\Models\CustomInvoice;
use App\Models\Order;
use App\Models\PaymentLink;
use App\Models\Setting;
use App\Services\CustomInvoiceService;
use App\Services\Payments\PaymentLinkService;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Payment links: one stable address for an order, a custom invoice or a free amount. Paysera is faked; what is
 * proven here is the link itself (signed token, no gateway call on a page view), the attempt bookkeeping, and
 * that a "paid" callback settles the right thing exactly once.
 */
class PaymentLinkTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN_URL = 'https://api.paysera.com/auth/realms/Paysera/protocol/openid-connect/token';

    private const ORDERS_URL = 'https://api.paysera.com/merchant-order/integration/v1/orders';

    private const LINKS_URL = 'https://api.paysera.com/checkout-payment-link/integration/v1/payment-links';

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Mail::fake();
        Cache::flush();

        foreach (['paysera_client_id' => 'test_client_id', 'paysera_client_secret' => 'test_client_secret'] as $key => $value) {
            Setting::updateOrCreate(['group' => 'payment', 'key' => $key], ['value' => $value, 'type' => SettingType::String]);
        }
    }

    /** Paysera answers with a new order id and hosted page each time it is asked. */
    private function fakePaysera(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response(['access_token' => 'fake_token', 'expires_in' => 3600], 200),
            self::ORDERS_URL => Http::sequence()
                ->push(['order_id' => 'pl-order-1'], 201)
                ->push(['order_id' => 'pl-order-2'], 201),
            self::LINKS_URL => Http::sequence()
                ->push(['payment_URL' => 'https://api.paysera.com/pay/one'], 201)
                ->push(['payment_URL' => 'https://api.paysera.com/pay/two'], 201),
        ]);
    }

    private function order(array $overrides = []): Order
    {
        return Order::factory()->create(array_merge([
            'user_id' => null,
            'guest_email' => 'buyer@example.com',
            'order_number' => 'ORD-PL-'.++$this->seq,
            'grand_total' => 125.00,
            'payment_method' => 'paysera',
            'payment_status' => PaymentStatus::Pending,
            'status' => OrderStatus::Pending,
        ], $overrides));
    }

    private function invoice(array $overrides = []): CustomInvoice
    {
        return CustomInvoice::create(array_merge([
            'document_type' => InvoiceDocumentType::Invoice,
            'invoice_number' => 'INV-PL-'.++$this->seq,
            'status' => CustomInvoiceStatus::Sent,
            'client_name' => 'Tomoko Spivey', 'client_email' => 'tomoko@example.com',
            'client_address_line1' => '2-2-24 Ogami', 'client_city' => 'Hiratsuka', 'client_country_code' => 'JP',
            'currency' => 'EUR', 'issue_date' => now()->toDateString(), 'due_date' => now()->addDays(14)->toDateString(),
            'items' => [['description' => 'Parts kit', 'part_number' => 'A2024101247', 'quantity' => 2, 'unit_price' => 100]],
            'vat_rate' => 21,
        ], $overrides));
    }

    private function links(): PaymentLinkService
    {
        return app(PaymentLinkService::class);
    }

    private function path(PaymentLink $link, string $suffix = ''): string
    {
        return '/'.$link->locale.'/pay/'.$link->token().$suffix;
    }

    /** A Paysera "order paid" callback for one of our attempts. */
    private function paidCallback(string $payseraOrderId, int $amountMinor, string $currency = 'EUR'): array
    {
        return [
            'event' => ['name' => 'status_updated', 'type' => 'order'],
            'order' => [
                'paysera_order_id' => $payseraOrderId,
                'merchant_order_id' => 'whatever',
                'amount' => $amountMinor,
                'amount_paid' => $amountMinor,
                'currency' => $currency,
                'status' => 'paid',
            ],
        ];
    }

    private function deliver(array $payload): void
    {
        app(PaymentService::class)->processSuccessfulPayseraPayment($payload);
    }

    // ---- the link and its token ------------------------------------------------------------

    #[Test]
    public function a_link_is_rebuilt_from_its_token_and_a_forged_one_is_refused(): void
    {
        $link = $this->links()->issueForOrder($this->order());

        $this->assertSame($link->id, PaymentLink::findByToken($link->token())?->id);
        $this->assertSame($link->id, $this->links()->issueForOrder(Order::find($link->payable_id))->id, 'asking again returns the same link');

        [$ref] = explode('-', $link->token());
        $this->assertNull(PaymentLink::findByToken($ref.'-'.str_repeat('0', 32)), 'wrong signature');
        $this->assertNull(PaymentLink::findByToken('AAAAAAAAAAAA-'.PaymentLink::signatureFor('AAAAAAAAAAAA')), 'signed but unknown ref');
        $this->assertNull(PaymentLink::findByToken('not-a-token'));
    }

    #[Test]
    public function an_order_link_stops_at_the_moment_the_unpaid_order_sweep_would_cancel_the_order(): void
    {
        Setting::updateOrCreate(['group' => 'orders', 'key' => 'online_payment_expiry_hours'], ['value' => '24', 'type' => SettingType::String]);
        Cache::flush();

        $order = $this->order();
        $link = $this->links()->issueForOrder($order);

        $this->assertEquals($order->created_at->copy()->addHours(24)->timestamp, $link->expires_at->timestamp);
    }

    #[Test]
    public function a_paid_or_cancelled_order_cannot_get_a_link(): void
    {
        $this->expectException(\RuntimeException::class);

        $this->links()->issueForOrder($this->order(['payment_status' => PaymentStatus::Paid]));
    }

    // ---- the public page ---------------------------------------------------------------------

    #[Test]
    public function opening_the_page_shows_what_is_due_and_never_contacts_the_gateway(): void
    {
        Http::fake();
        $link = $this->links()->issueForOrder($this->order());

        $this->get($this->path($link))
            ->assertOk()
            ->assertSee(__('payment_link.pay_now'))
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        Http::assertNothingSent();
        $this->assertDatabaseCount('payment_link_attempts', 0);
    }

    #[Test]
    public function an_unknown_token_is_a_404_and_a_cancelled_or_expired_link_is_gone(): void
    {
        $this->get('/en/pay/AAAAAAAAAAAA-'.PaymentLink::signatureFor('AAAAAAAAAAAA'))->assertNotFound();

        $cancelled = $this->links()->issueStandalone('10', 'EUR');
        $this->links()->cancel($cancelled);
        $this->get($this->path($cancelled))->assertStatus(410);

        $expired = $this->links()->issueStandalone('10', 'EUR');
        $expired->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->get($this->path($expired))->assertStatus(410);
    }

    #[Test]
    public function pressing_pay_opens_the_hosted_page_and_a_second_press_reuses_it(): void
    {
        $this->fakePaysera();
        $order = $this->order();
        $link = $this->links()->issueForOrder($order);

        $this->post($this->path($link))->assertRedirect('https://api.paysera.com/pay/one');
        $this->post($this->path($link))->assertRedirect('https://api.paysera.com/pay/one');

        $this->assertDatabaseCount('payment_link_attempts', 1);
        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'gateway' => 'paysera', 'transaction_id' => 'pl-order-1', 'status' => 'pending']);

        $orderCalls = Http::recorded(fn (Request $r): bool => $r->url() === self::ORDERS_URL);
        $this->assertCount(1, $orderCalls);
        $this->assertSame(12500, $orderCalls->first()[0]['purchase']['amount']);
    }

    #[Test]
    public function pressing_pay_after_the_window_opens_a_new_paysera_order(): void
    {
        $this->fakePaysera();
        $link = $this->links()->issueStandalone('50', 'EUR', 'Deposit');

        $this->post($this->path($link))->assertRedirect('https://api.paysera.com/pay/one');
        $this->travel(30)->minutes();
        $this->post($this->path($link))->assertRedirect('https://api.paysera.com/pay/two');

        $this->assertDatabaseCount('payment_link_attempts', 2);
    }

    // ---- settling ------------------------------------------------------------------------------

    #[Test]
    public function a_paid_callback_settles_the_order_and_closes_its_link(): void
    {
        $this->fakePaysera();
        $order = $this->order();
        $link = $this->links()->issueForOrder($order);
        $this->post($this->path($link));

        $this->deliver($this->paidCallback('pl-order-1', 12500));

        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame(PaymentLinkStatus::Paid, $link->fresh()->status);
        $this->assertDatabaseHas('payment_link_attempts', ['paysera_order_id' => 'pl-order-1', 'status' => 'paid']);
    }

    #[Test]
    public function a_paid_callback_for_a_free_amount_closes_the_link(): void
    {
        $this->fakePaysera();
        $link = $this->links()->issueStandalone('50', 'EUR', 'Deposit');
        $this->post($this->path($link));

        $this->deliver($this->paidCallback('pl-order-1', 5000));

        $link->refresh();
        $this->assertSame(PaymentLinkStatus::Paid, $link->status);
        $this->assertSame('50.00', (string) $link->paid_amount);
        $this->get($this->path($link))->assertOk()->assertSee(__('payment_link.paid_heading'));
    }

    #[Test]
    public function a_paid_callback_for_an_invoice_records_the_payment_and_marks_it_paid(): void
    {
        $this->fakePaysera();
        $invoice = $this->invoice(); // 2 x 100 + 21% VAT = 242.00
        $link = $this->links()->issueForInvoice($invoice);
        $this->assertSame('242.00', (string) $link->amount);
        $this->post($this->path($link));

        $this->deliver($this->paidCallback('pl-order-1', 24200));

        $invoice->refresh();
        $this->assertSame(CustomInvoiceStatus::Paid, $invoice->status);
        $this->assertSame('242.00', $invoice->amountPaid());
        $this->assertDatabaseHas('custom_invoice_payments', ['custom_invoice_id' => $invoice->id, 'method' => 'online', 'reference' => 'pl-order-1']);
    }

    #[Test]
    public function an_invoice_link_asks_for_the_balance_that_is_left_not_the_old_total(): void
    {
        $this->fakePaysera();
        $invoice = $this->invoice();
        $link = $this->links()->issueForInvoice($invoice);

        app(CustomInvoiceService::class)->recordPayment($invoice, '100.00');

        $this->post($this->path($link))->assertRedirect('https://api.paysera.com/pay/one');

        $this->assertSame('142.00', (string) $link->fresh()->amount);
        $orderCalls = Http::recorded(fn (Request $r): bool => $r->url() === self::ORDERS_URL);
        $this->assertSame(14200, $orderCalls->first()[0]['purchase']['amount']);
    }

    #[Test]
    public function a_second_payment_for_the_same_link_is_not_booked_twice(): void
    {
        $this->fakePaysera();
        $invoice = $this->invoice();
        $link = $this->links()->issueForInvoice($invoice);

        $this->post($this->path($link));
        $this->travel(30)->minutes();
        $this->post($this->path($link)); // a second, separate Paysera order

        $this->deliver($this->paidCallback('pl-order-1', 24200));
        $this->deliver($this->paidCallback('pl-order-2', 24200)); // the customer paid both

        $this->assertSame('242.00', $invoice->fresh()->amountPaid(), 'only one payment is booked; the other is flagged for a refund');
        $this->assertSame(1, $invoice->payments()->count());
    }

    #[Test]
    public function money_that_does_not_cover_the_amount_is_not_booked(): void
    {
        $this->fakePaysera();
        $link = $this->links()->issueStandalone('50', 'EUR');
        $this->post($this->path($link));

        try {
            $this->deliver($this->paidCallback('pl-order-1', 1000));
            $this->fail('A short payment must be refused so the queue retries and the failure is loud.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('does not cover', $e->getMessage());
        }

        $this->assertSame(PaymentLinkStatus::Active, $link->fresh()->status);
    }

    #[Test]
    public function a_payment_in_another_currency_is_not_booked(): void
    {
        $this->fakePaysera();
        $link = $this->links()->issueStandalone('50', 'EUR');
        $this->post($this->path($link));

        $this->expectException(\RuntimeException::class);

        $this->deliver($this->paidCallback('pl-order-1', 5000, 'USD'));
    }

    #[Test]
    public function an_order_paid_another_way_closes_its_link(): void
    {
        $order = $this->order();
        $link = $this->links()->issueForOrder($order);

        $order->update(['payment_status' => PaymentStatus::Paid]);

        $this->get($this->path($link))->assertOk()->assertSee(__('payment_link.paid_heading'));
        $this->assertSame(PaymentLinkStatus::Paid, $link->fresh()->status);
    }
}
