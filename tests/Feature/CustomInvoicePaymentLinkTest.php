<?php

namespace Tests\Feature;

use App\Enums\CustomInvoiceStatus;
use App\Enums\InvoiceDocumentType;
use App\Enums\InvoicePaymentMethod;
use App\Enums\SettingType;
use App\Mail\CustomInvoiceMail;
use App\Mail\CustomInvoiceReminderMail;
use App\Models\CustomInvoice;
use App\Models\PaymentLink;
use App\Models\Setting;
use App\Services\CustomInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A custom invoice set to "Online payment link": with no address pasted by hand, the system issues its own payment
 * link when the document is sent, and the same link goes into the email, the PDF and every reminder.
 */
class CustomInvoicePaymentLinkTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Cache::flush();

        foreach (['paysera_client_id' => 'test_client_id', 'paysera_client_secret' => 'test_client_secret'] as $key => $value) {
            Setting::updateOrCreate(['group' => 'payment', 'key' => $key], ['value' => $value, 'type' => SettingType::String]);
        }
    }

    private function invoice(array $overrides = []): CustomInvoice
    {
        return CustomInvoice::create(array_merge([
            'document_type' => InvoiceDocumentType::Invoice,
            'invoice_number' => 'INV-LK-'.++$this->seq,
            'status' => CustomInvoiceStatus::Draft,
            'client_name' => 'Tomoko Spivey', 'client_email' => 'tomoko@example.com',
            'client_address_line1' => '2-2-24 Ogami', 'client_city' => 'Hiratsuka', 'client_country_code' => 'JP',
            'currency' => 'EUR', 'issue_date' => now()->toDateString(), 'due_date' => now()->subDays(5)->toDateString(),
            'items' => [['description' => 'Parts kit', 'part_number' => 'A2024101247', 'quantity' => 2, 'unit_price' => 100]],
            'vat_rate' => 21,
            'payment_method' => InvoicePaymentMethod::PaymentLink,
            'language' => 'en',
        ], $overrides));
    }

    private function service(): CustomInvoiceService
    {
        return app(CustomInvoiceService::class);
    }

    #[Test]
    public function sending_issues_a_link_for_the_balance_and_puts_it_in_the_email_and_the_pdf(): void
    {
        $invoice = $this->invoice();
        $this->assertNull($invoice->onlinePayUrl(), 'nothing is issued while the document is only a draft');

        $this->service()->send($invoice);

        $link = PaymentLink::where('payable_type', 'custom_invoice')->where('payable_id', $invoice->id)->firstOrFail();
        $this->assertSame('242.00', (string) $link->amount);
        $this->assertSame(1, $link->sent_count);

        $url = $invoice->refresh()->onlinePayUrl();
        $this->assertStringContainsString('/en/pay/'.$link->token(), (string) $url);

        Mail::assertSent(CustomInvoiceMail::class, fn (CustomInvoiceMail $m): bool => str_contains($m->render(), $url));
        $this->assertStringContainsString($url, $this->service()->html($invoice), 'the PDF carries the same address');
    }

    #[Test]
    public function a_reminder_carries_the_same_link_and_does_not_make_a_second_one(): void
    {
        $invoice = $this->invoice();
        $this->service()->send($invoice);
        $url = $invoice->refresh()->onlinePayUrl();

        $this->service()->sendReminder($invoice->refresh());

        Mail::assertSent(CustomInvoiceReminderMail::class, fn (CustomInvoiceReminderMail $m): bool => str_contains($m->render(), (string) $url));
        $this->assertSame(1, PaymentLink::count());
        $this->assertSame(2, PaymentLink::first()->sent_count, 'one delivery with the invoice, one with the reminder');
    }

    #[Test]
    public function an_address_pasted_by_hand_wins_and_no_link_is_made(): void
    {
        $invoice = $this->invoice(['payment_link_url' => 'https://pay.example.com/abc']);

        $this->service()->send($invoice);

        $this->assertSame('https://pay.example.com/abc', $invoice->refresh()->onlinePayUrl());
        $this->assertSame(0, PaymentLink::count());
    }

    #[Test]
    public function other_payment_methods_never_get_a_link(): void
    {
        $invoice = $this->invoice(['payment_method' => InvoicePaymentMethod::BankTransfer]);

        $this->service()->send($invoice);

        $this->assertSame(0, PaymentLink::count());
        $this->assertNull($invoice->refresh()->onlinePayUrl());
    }

    #[Test]
    public function a_quotation_never_asks_to_be_paid(): void
    {
        $quote = $this->invoice(['document_type' => InvoiceDocumentType::Quote, 'invoice_number' => 'QUO-LK-1']);

        $this->service()->send($quote);

        $this->assertSame(0, PaymentLink::count());
    }

    #[Test]
    public function an_invoice_that_cannot_make_a_link_is_still_sent(): void
    {
        $invoice = $this->invoice(['client_email' => 'tomoko@example.com']);
        $this->service()->recordPayment($invoice->forceFill(['status' => CustomInvoiceStatus::Sent]), '242.00');
        $invoice->refresh();

        // Paid in full: there is nothing left to pay, so no link — and sending the copy still works.
        $this->service()->send($invoice);

        $this->assertSame(0, PaymentLink::count());
        Mail::assertSent(CustomInvoiceMail::class);
    }

    #[Test]
    public function the_pdf_of_a_draft_preview_never_creates_a_link(): void
    {
        $invoice = $this->invoice();

        $this->service()->html($invoice);

        $this->assertSame(0, PaymentLink::count());
    }
}
