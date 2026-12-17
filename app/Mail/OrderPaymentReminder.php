<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

/**
 * The single reminder an unpaid order gets, a few hours before it would be cancelled automatically.
 * An online order carries a "Pay now" button (its payment link); a bank-transfer order carries the bank
 * details instead (same figures as the instructions email it already received).
 */
class OrderPaymentReminder extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array{bank_name?: string, iban?: string, bic?: string, account_holder?: string, reference?: string, amount?: mixed, currency?: string}|null  $bank
     */
    public function __construct(
        public readonly Order $order,
        public readonly ?string $payUrl,
        public readonly ?array $bank,
        public readonly Carbon $deadline,
        string $locale = 'en',
    ) {
        $this->locale = $locale;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('payment_mail.reminder_subject', ['order_number' => $this->order->order_number], $this->locale),
            tags: ['order-payment-reminder'],
            metadata: [
                'order_id' => $this->order->id,
                'template_type' => 'order_payment_reminder',
            ],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.order-payment-reminder',
            text: 'emails.order-payment-reminder-text',
            with: [
                'order' => $this->order,
                'payUrl' => $this->payUrl,
                'bank' => $this->bank,
                'deadline' => $this->deadline,
                'locale' => $this->locale,
            ],
        );
    }
}
