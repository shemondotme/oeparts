<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTransactionStatus;
use App\Enums\SettingType;
use App\Mail\OrderPaymentReminder;
use App\Mail\PaymentLinkMail;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentLink;
use App\Models\Setting;
use App\Models\User;
use App\Services\Payments\PaymentLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The single "your order is waiting" email, and the payment-link email an admin sends by hand. Online orders get a
 * Pay-now button, bank-transfer orders the bank details; each order is reminded at most once.
 */
class OrderPaymentReminderTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Cache::flush();

        $this->setting('payment', 'paysera_client_id', 'test_client_id');
        $this->setting('payment', 'paysera_client_secret', 'test_client_secret');
        $this->setting('orders', 'online_payment_expiry_hours', '24');
        $this->setting('orders', 'bank_transfer_expiry_hours', '48');
        $this->setting('orders', 'payment_reminder_enabled', 'true');
        $this->setting('orders', 'payment_reminder_hours_before', '6');
    }

    private function setting(string $group, string $key, string $value): void
    {
        Setting::updateOrCreate(['group' => $group, 'key' => $key], ['value' => $value, 'type' => SettingType::String]);
        Cache::flush();
    }

    private function bankDetails(): void
    {
        foreach (['bank_name' => 'SEB', 'bank_iban' => 'LT601010012345678901', 'bank_bic' => 'CBVILT2X', 'bank_account_holder' => 'UAB OeParts'] as $key => $value) {
            $this->setting('payment', $key, $value);
        }
    }

    private function order(string $method, int $hoursOld, array $overrides = []): Order
    {
        return Order::factory()->create(array_merge([
            'user_id' => null,
            'guest_email' => 'buyer@example.com',
            'order_number' => 'ORD-RM-'.++$this->seq,
            'grand_total' => 125.00,
            'payment_method' => $method,
            'payment_status' => PaymentStatus::Pending,
            'status' => OrderStatus::Pending,
            'locale' => 'en',
            'created_at' => now()->subHours($hoursOld),
        ], $overrides));
    }

    private function remind(): void
    {
        Artisan::call('oeparts:orders:remind-unpaid');
    }

    // ---- when a reminder goes out ----------------------------------------------------------------

    #[Test]
    public function an_unpaid_online_order_is_reminded_once_a_few_hours_before_it_is_cancelled(): void
    {
        $order = $this->order('paysera', 19); // limit 24 h, reminder 6 h before = from hour 18

        $this->remind();

        Mail::assertSent(OrderPaymentReminder::class, function (OrderPaymentReminder $mail) use ($order): bool {
            return $mail->hasTo('buyer@example.com')
                && $mail->order->is($order)
                && str_contains((string) $mail->payUrl, '/en/pay/')
                && $mail->bank === null;
        });
        $this->assertNotNull($order->fresh()->payment_reminder_sent_at);
        $this->assertSame(1, PaymentLink::count());
        $this->assertSame(1, PaymentLink::first()->sent_count);

        $this->remind(); // the next hourly run
        Mail::assertSent(OrderPaymentReminder::class, 1);
    }

    #[Test]
    public function an_order_is_not_reminded_too_early_or_after_it_should_already_be_cancelled(): void
    {
        $this->order('paysera', 10);
        $this->order('paysera', 25);

        $this->remind();

        Mail::assertNothingSent();
    }

    #[Test]
    public function a_bank_transfer_order_gets_the_bank_details_not_a_button(): void
    {
        $this->bankDetails();
        $order = $this->order('bank_transfer', 43); // limit 48 h, reminder from hour 42

        $this->remind();

        Mail::assertSent(OrderPaymentReminder::class, function (OrderPaymentReminder $mail): bool {
            return $mail->payUrl === null
                && ($mail->bank['iban'] ?? null) === 'LT601010012345678901'
                && str_contains((string) ($mail->bank['reference'] ?? ''), 'ORD-RM-');
        });
        $this->assertNotNull($order->fresh()->payment_reminder_sent_at);
        $this->assertSame(0, PaymentLink::count(), 'a bank-transfer reminder needs no payment link');
    }

    #[Test]
    public function a_customer_who_already_uploaded_proof_of_the_transfer_is_not_nagged(): void
    {
        $this->bankDetails();
        $order = $this->order('bank_transfer', 43);
        Payment::create([
            'order_id' => $order->id, 'gateway' => PaymentGateway::BankTransfer, 'status' => PaymentTransactionStatus::Pending,
            'amount' => 125, 'gateway_response' => ['proof_path' => 'payment-proofs/x.pdf'],
        ]);

        $this->remind();

        Mail::assertNothingSent();
    }

    #[Test]
    public function paid_cancelled_and_unreachable_orders_get_nothing(): void
    {
        $this->order('paysera', 19, ['payment_status' => PaymentStatus::Paid]);
        $this->order('paysera', 19, ['status' => OrderStatus::Cancelled]);
        $this->order('paysera', 19, ['guest_email' => null]);

        $this->remind();

        Mail::assertNothingSent();
    }

    #[Test]
    public function the_switch_and_a_zero_limit_turn_reminders_off(): void
    {
        $order = $this->order('paysera', 19);

        $this->setting('orders', 'payment_reminder_enabled', 'false');
        $this->remind();
        Mail::assertNothingSent();

        $this->setting('orders', 'payment_reminder_enabled', 'true');
        $this->setting('orders', 'online_payment_expiry_hours', '0'); // never cancelled automatically
        $this->remind();
        Mail::assertNothingSent();
        $this->assertNull($order->fresh()->payment_reminder_sent_at);
    }

    #[Test]
    public function without_a_reachable_payment_provider_an_online_order_is_left_alone_and_stays_eligible(): void
    {
        $this->setting('payment', 'paysera_client_secret', '');
        $order = $this->order('paysera', 19);

        $this->remind();

        Mail::assertNothingSent();
        $this->assertNull($order->fresh()->payment_reminder_sent_at, 'nothing was claimed, so a later run can still remind');
    }

    #[Test]
    public function a_reminder_that_cannot_be_built_releases_its_claim_so_a_later_run_can_try_again(): void
    {
        // No bank details configured: building the bank-transfer reminder fails.
        $order = $this->order('bank_transfer', 43);

        $this->remind();

        Mail::assertNothingSent();
        $this->assertNull($order->fresh()->payment_reminder_sent_at);
    }

    // ---- the pay-link email an admin sends -----------------------------------------------------

    #[Test]
    public function the_payment_link_email_goes_to_the_customer_and_is_counted(): void
    {
        $link = app(PaymentLinkService::class)->issueStandalone('50', 'EUR', 'Deposit for part A-1', 'client@example.com', 'de');

        app(PaymentLinkService::class)->email($link, null, 'Thank you for your order.');

        Mail::assertSent(PaymentLinkMail::class, fn (PaymentLinkMail $m): bool => $m->hasTo('client@example.com') && $m->customMessage === 'Thank you for your order.');
        $this->assertSame(1, $link->fresh()->sent_count);
    }

    #[Test]
    public function the_payment_link_email_refuses_a_bad_address_and_a_dead_link(): void
    {
        $service = app(PaymentLinkService::class);
        $link = $service->issueStandalone('50', 'EUR');

        try {
            $service->email($link, 'not-an-email');
            $this->fail('A bad address must be refused.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('email address', $e->getMessage());
        }

        $service->cancel($link);
        $this->expectException(\RuntimeException::class);
        $service->email($link, 'client@example.com');
    }

    /** @return array<string, array{0: string}> */
    public static function locales(): array
    {
        return ['en' => ['en'], 'de' => ['de'], 'es' => ['es'], 'fr' => ['fr'], 'lt' => ['lt']];
    }

    #[Test]
    #[DataProvider('locales')]
    public function every_email_renders_in_every_language_and_never_names_the_payment_provider(string $locale): void
    {
        $service = app(PaymentLinkService::class);
        $link = $service->issueStandalone('50', 'EUR', 'Deposit', 'client@example.com', $locale);
        $order = $this->order('paysera', 19, ['locale' => $locale]);
        $bank = ['bank_name' => 'SEB', 'iban' => 'LT601010012345678901', 'bic' => 'CBVILT2X', 'account_holder' => 'UAB OeParts', 'reference' => 'OEM-1', 'amount' => '125.00', 'currency' => 'EUR'];

        $rendered = [
            (new PaymentLinkMail($link, $service->url($link), 'A note'))->render(),
            (new OrderPaymentReminder($order, 'https://shop.test/pay/x', null, now()->addHours(6), $locale))->render(),
            (new OrderPaymentReminder($order, null, $bank, now()->addHours(6), $locale))->render(),
        ];

        foreach ($rendered as $html) {
            $this->assertStringNotContainsString('paysera', strtolower(strip_tags($html)), 'customer copy must not name the payment provider');
            $this->assertStringNotContainsString('payment_mail.', $html, 'a translation key is missing in '.$locale);
        }
    }

    // ---- the customer's account page -----------------------------------------------------------

    #[Test]
    public function the_account_page_of_an_unpaid_online_order_offers_pay_now(): void
    {
        $user = User::factory()->create();
        $order = $this->order('paysera', 2, ['user_id' => $user->id, 'guest_email' => null]);

        $this->actingAs($user, 'web')
            ->get(route('frontend.account.order.detail', ['lang' => 'en', 'order' => $order->id]))
            ->assertOk()
            ->assertSee('/en/pay/', false)
            ->assertSee(__('payment_link.pay_now'));
    }

    #[Test]
    public function the_account_page_of_a_paid_order_offers_no_pay_now(): void
    {
        $user = User::factory()->create();
        $order = $this->order('paysera', 2, ['user_id' => $user->id, 'guest_email' => null, 'payment_status' => PaymentStatus::Paid]);

        $this->actingAs($user, 'web')
            ->get(route('frontend.account.order.detail', ['lang' => 'en', 'order' => $order->id]))
            ->assertOk()
            ->assertDontSee('/en/pay/', false);
    }
}
