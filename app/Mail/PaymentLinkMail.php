<?php

namespace App\Mail;

use App\Models\PaymentLink;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * "Here is your payment link": sent by an admin for an order or a free-standing amount. It carries the amount,
 * what it is for, and one button to the link's page (the customer never sees the payment provider's own
 * address, and the provider is not named). Invoices carry their link inside the invoice email instead.
 */
class PaymentLinkMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly PaymentLink $link,
        public readonly string $url,
        public readonly ?string $customMessage = null,
    ) {
        $this->locale = $link->locale;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('payment_mail.link_subject', [
                'description' => $this->link->description ?: __('payment_mail.link_default_description', [], $this->locale),
                'site' => settings('general.site_name', 'OeParts'),
            ], $this->locale),
            tags: ['payment-link'],
            metadata: [
                'payment_link_id' => $this->link->id,
                'template_type' => 'payment_link',
            ],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.payment-link',
            text: 'emails.payment-link-text',
            with: [
                'link' => $this->link,
                'url' => $this->url,
                'locale' => $this->locale,
                'customMessage' => $this->customMessage,
            ],
        );
    }
}
