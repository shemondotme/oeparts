<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the customer that the delivery / billing details of their order were corrected, and shows the new ones. */
class OrderDetailsChanged extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Order $order,
        string $locale = 'en',
    ) {
        $this->locale = $locale;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: trans('emails.order_details_changed.subject', ['order_number' => $this->order->order_number], $this->locale),
            tags: ['order-details-changed'],
            metadata: ['order_id' => $this->order->id, 'template_type' => 'order_details_changed'],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.order-details-changed',
            text: 'emails.order-details-changed-text',
            with: ['order' => $this->order, 'locale' => $this->locale],
        );
    }
}
