<?php

namespace App\Services\Payments;

use App\Enums\AdminNotificationCategory;
use App\Enums\CustomInvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentGateway;
use App\Enums\PaymentLinkStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTransactionStatus;
use App\Mail\PaymentLinkMail;
use App\Models\CustomInvoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentLink;
use App\Models\PaymentLinkAttempt;
use App\Services\AdminNotificationService;
use App\Services\CustomInvoiceService;
use App\Support\Payments\PayseraWebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Issues and settles payment links: one stable address (/{lang}/pay/{token}) for an order, a custom invoice
 * or a free-standing amount, whatever channel it travels through (checkout, an email, a reminder, a PDF).
 *
 * Paysera is only contacted when the customer actually presses "Pay" (begin()), never when a link is issued
 * or emailed. Every click that needs a new Paysera order is recorded as an attempt, and a payment on ANY
 * attempt settles the link.
 */
class PaymentLinkService
{
    /** A second press within this window goes back to the same hosted page instead of opening another order. */
    private const ATTEMPT_REUSE_MINUTES = 20;

    private const LOCALES = ['en', 'de', 'es', 'fr', 'lt'];

    public function __construct(private PayseraGateway $gateway) {}

    // ---- issuing -------------------------------------------------------------------------------

    /**
     * The link for a storefront order — the existing one while it still matches, otherwise a fresh one.
     *
     * @throws \RuntimeException when the order cannot be paid any more
     */
    public function issueForOrder(Order $order, ?int $adminId = null): PaymentLink
    {
        if ($order->payment_status === PaymentStatus::Paid
            || in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Refunded], true)) {
            throw new \RuntimeException('This order cannot be paid any more.');
        }

        $expiresAt = $this->orderDeadline($order);
        if ($expiresAt->isPast()) {
            throw new \RuntimeException('The payment window of this order has closed.');
        }

        return $this->reuseOrIssue(PaymentLink::PAYABLE_ORDER, $order->id, bcmul((string) $order->grand_total, '1', 2), strtoupper((string) settings('general.currency', 'EUR')), [
            'description' => 'Order #'.$order->order_number,
            'payer_email' => $order->recipientEmail(),
            'locale' => $this->locale($order->mailLocale()),
            'expires_at' => $expiresAt,
        ], $adminId);
    }

    /**
     * The link for what a client still owes on an invoice or proforma (the balance, not the total).
     *
     * @throws \RuntimeException when there is nothing to pay
     */
    public function issueForInvoice(CustomInvoice $invoice, ?int $adminId = null): PaymentLink
    {
        if (! $invoice->document_type->requestsPayment()
            || in_array($invoice->status, [CustomInvoiceStatus::Paid, CustomInvoiceStatus::Cancelled], true)) {
            throw new \RuntimeException('This document cannot be paid online.');
        }

        $balance = $invoice->balanceDue();
        if (bccomp($balance, '0', 2) <= 0) {
            throw new \RuntimeException('Nothing is left to pay on this document.');
        }

        return $this->reuseOrIssue(PaymentLink::PAYABLE_INVOICE, $invoice->id, $balance, strtoupper((string) $invoice->currency), [
            'description' => $invoice->invoice_number,
            'payer_email' => $invoice->client_email,
            'locale' => $this->locale($invoice->language),
            'expires_at' => now()->addDays($this->validityDays()),
        ], $adminId);
    }

    /** A link for an amount that belongs to no order or invoice (a deposit, a one-off charge). */
    public function issueStandalone(string $amount, string $currency, ?string $description = null, ?string $email = null, string $locale = 'en', ?int $adminId = null, ?int $validityDays = null): PaymentLink
    {
        $amount = number_format((float) str_replace(',', '.', $amount), 2, '.', '');
        if (bccomp($amount, '0', 2) <= 0) {
            throw new \RuntimeException('The amount must be more than zero.');
        }

        return $this->create(null, null, $amount, strtoupper($currency), [
            'description' => $description,
            'payer_email' => $email,
            'locale' => $this->locale($locale),
            'expires_at' => now()->addDays($validityDays ?? $this->validityDays()),
        ], $adminId);
    }

    public function url(PaymentLink $link): string
    {
        return route('frontend.pay.show', ['lang' => $link->locale, 'token' => $link->token()]);
    }

    public function cancel(PaymentLink $link): void
    {
        if ($link->status === PaymentLinkStatus::Active) {
            $link->forceFill(['status' => PaymentLinkStatus::Cancelled])->save();
        }
    }

    /**
     * Email the link to the customer ("here is your payment link") and count the delivery.
     *
     * @throws \RuntimeException when there is nobody to send it to or the link no longer works
     */
    public function email(PaymentLink $link, ?string $to = null, ?string $message = null): void
    {
        $to = trim((string) ($to ?: $link->payer_email));

        if ($to === '' || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            throw new \RuntimeException('There is no valid email address to send the link to.');
        }

        if (! $link->isUsable()) {
            throw new \RuntimeException('This payment link is no longer valid.');
        }

        Mail::to($to)->send(new PaymentLinkMail($link, $this->url($link), filled($message) ? trim((string) $message) : null));

        $this->recordSent($link);
    }

    /** The usable link already issued for this invoice, if any (never creates one). */
    public function activeFor(CustomInvoice $invoice): ?PaymentLink
    {
        return PaymentLink::where('payable_type', PaymentLink::PAYABLE_INVOICE)
            ->where('payable_id', $invoice->id)
            ->where('status', PaymentLinkStatus::Active)
            ->latest('id')
            ->get()
            ->first(fn (PaymentLink $l): bool => ! $l->isExpired());
    }

    /** The address of the invoice's link, or null while it has none. */
    public function existingUrlFor(CustomInvoice $invoice): ?string
    {
        $link = $this->activeFor($invoice);

        return $link ? $this->url($link) : null;
    }

    public function recordSentForInvoice(CustomInvoice $invoice): void
    {
        if ($link = $this->activeFor($invoice)) {
            $this->recordSent($link);
        }
    }

    /** Count a delivery (email sent, reminder sent) against the link. */
    public function recordSent(PaymentLink $link): void
    {
        $link->forceFill(['sent_count' => $link->sent_count + 1, 'last_sent_at' => now()])->save();
    }

    // ---- paying --------------------------------------------------------------------------------

    /**
     * Bring the link in line with what it pays for, just before it is shown or used: an order or invoice that was
     * paid or cancelled another way closes the link, and an invoice whose balance moved (a part payment was
     * recorded after the link was issued) asks for the new balance, never the old one.
     */
    public function syncWithPayable(PaymentLink $link): PaymentLink
    {
        if ($link->status !== PaymentLinkStatus::Active) {
            return $link;
        }

        $payable = $link->payable();

        if ($payable instanceof Order) {
            if ($payable->payment_status === PaymentStatus::Paid) {
                $link->forceFill(['status' => PaymentLinkStatus::Paid, 'paid_at' => $link->paid_at ?? now()])->save();
            } elseif (in_array($payable->status, [OrderStatus::Cancelled, OrderStatus::Refunded], true)) {
                $this->cancel($link);
            }
        } elseif ($payable instanceof CustomInvoice) {
            if ($payable->status === CustomInvoiceStatus::Cancelled) {
                $this->cancel($link);
            } elseif ($payable->status === CustomInvoiceStatus::Paid || bccomp($payable->balanceDue(), '0', 2) <= 0) {
                $link->forceFill(['status' => PaymentLinkStatus::Paid, 'paid_at' => $link->paid_at ?? now()])->save();
            } elseif (bccomp($payable->balanceDue(), (string) $link->amount, 2) !== 0) {
                $link->forceFill(['amount' => $payable->balanceDue()])->save();
            }
        } elseif ($link->payable_type !== null) {
            $this->cancel($link); // the order or invoice no longer exists
        }

        return $link->refresh();
    }

    /**
     * Open (or go back to) the hosted payment page for a link and return the attempt holding its address.
     *
     * @throws \RuntimeException when the link is not payable or Paysera refuses
     */
    public function begin(PaymentLink $link): PaymentLinkAttempt
    {
        $link = $this->syncWithPayable($link);

        if (! $link->isUsable()) {
            throw new \RuntimeException('This payment link is no longer valid.');
        }

        $amount = (string) $link->amount;

        $recent = $link->attempts()
            ->where('status', 'pending')
            ->where('created_at', '>=', now()->subMinutes(self::ATTEMPT_REUSE_MINUTES))
            ->latest('id')
            ->get()
            ->first(fn (PaymentLinkAttempt $a): bool => ($a->gateway_response['amount'] ?? null) === $amount);

        if ($recent) {
            return $recent;
        }

        $payable = $link->payable();
        $reference = match (true) {
            $payable instanceof Order => $payable->order_number,
            $payable instanceof CustomInvoice => $payable->invoice_number,
            default => 'PL-'.$link->ref,
        };

        $hosted = $this->gateway->createHostedLink([
            'reference' => $reference,
            'amount_minor' => (int) bcmul($amount, '100', 0),
            'currency' => $link->currency,
            'name' => $link->description ?: 'Payment '.$link->ref,
            'locale' => $link->locale,
            'email' => $link->payer_email,
            'success_url' => route('frontend.pay.done', ['lang' => $link->locale, 'token' => $link->token()]),
            'failure_url' => route('frontend.pay.show', ['lang' => $link->locale, 'token' => $link->token()]),
            'log' => ['payment_link_id' => $link->id],
        ]);

        return DB::transaction(function () use ($link, $hosted, $amount): PaymentLinkAttempt {
            // A storefront order keeps its usual payments row: the existing webhook path settles the order
            // (status, invoice number, confirmation email) exactly as it does for a checkout payment.
            if ($link->payable_type === PaymentLink::PAYABLE_ORDER) {
                Payment::create([
                    'order_id' => $link->payable_id,
                    'gateway' => PaymentGateway::Paysera,
                    'transaction_id' => $hosted['order_id'],
                    'status' => PaymentTransactionStatus::Pending,
                    'amount' => $amount,
                    'gateway_response' => ['order' => $hosted['order'], 'link' => $hosted['link']],
                ]);
            }

            return $link->attempts()->create([
                'paysera_order_id' => $hosted['order_id'],
                'payment_url' => $hosted['payment_url'],
                'status' => 'pending',
                'gateway_response' => ['amount' => $amount, 'order' => $hosted['order'], 'link' => $hosted['link']],
            ]);
        });
    }

    // ---- webhook -------------------------------------------------------------------------------

    /**
     * Settle the link behind a Paysera "paid" callback. Returns false when the Paysera order is not one of ours
     * (so the caller carries on with its own lookup). Throws when money arrived that must NOT be booked
     * (wrong amount or currency): the queue retries and the failure is loud, like the order path.
     */
    public function handlePaid(PayseraWebhookEvent $event, array $webhookData): bool
    {
        $attempt = $event->payseraOrderId
            ? PaymentLinkAttempt::where('paysera_order_id', $event->payseraOrderId)->first()
            : null;

        if (! $attempt) {
            return false;
        }

        $outcome = DB::transaction(function () use ($attempt, $event, $webhookData): array {
            /** @var PaymentLink $link */
            $link = PaymentLink::whereKey($attempt->payment_link_id)->lockForUpdate()->firstOrFail();
            $attemptAmount = (string) ($attempt->gateway_response['amount'] ?? $link->amount);

            $expectedMinor = (int) bcmul($attemptAmount, '100', 0);
            if ($event->amountPaid !== null && $event->amountPaid < $expectedMinor) {
                Log::critical('Payment link: Paysera reports paid but amount_paid is below the amount — NOT booked', [
                    'payment_link_id' => $link->id, 'expected_minor_units' => $expectedMinor, 'amount_paid' => $event->amountPaid,
                ]);
                throw new \RuntimeException('Paysera amount_paid does not cover the payment link amount');
            }

            if ($event->currency !== null && strtoupper($event->currency) !== $link->currency) {
                Log::critical('Payment link: Paysera paid callback is in an unexpected currency — NOT booked', [
                    'payment_link_id' => $link->id, 'expected' => $link->currency, 'received' => $event->currency,
                ]);
                throw new \RuntimeException('Paysera currency does not match the payment link currency');
            }

            $attempt->forceFill(['status' => 'paid'])->save();

            if ($link->status === PaymentLinkStatus::Paid && $link->paid_at !== null) {
                return ['link' => $link, 'issue' => 'The link was already paid through another attempt — the customer has paid twice and needs a refund.'];
            }

            $link->forceFill([
                'status' => PaymentLinkStatus::Paid,
                'paid_at' => now(),
                'paid_amount' => $attemptAmount,
                'gateway_response' => ['webhook' => $webhookData],
            ])->save();

            $issue = null;
            $payable = $link->payable();

            if ($payable instanceof CustomInvoice) {
                $issue = $this->bookOnInvoice($payable, $attemptAmount, (string) $event->payseraOrderId);
            } elseif ($payable === null && $link->payable_type !== null) {
                $issue = 'The order or invoice this link was for no longer exists.';
            }

            return ['link' => $link, 'issue' => $issue];
        });

        /** @var PaymentLink $link */
        $link = $outcome['link'];

        $this->alertAdmins($link, $outcome['issue']);

        return true;
    }

    /**
     * A storefront order was just settled by the order path (PaymentService): mirror that on its link and
     * attempt. A no-op for a Paysera order that never came from a link.
     */
    public function markPaidByPayseraOrder(string $payseraOrderId, string $amount): void
    {
        $attempt = PaymentLinkAttempt::where('paysera_order_id', $payseraOrderId)->first();

        if (! $attempt) {
            return;
        }

        $attempt->forceFill(['status' => 'paid'])->save();

        PaymentLink::whereKey($attempt->payment_link_id)
            ->where('status', '!=', PaymentLinkStatus::Paid->value)
            ->update(['status' => PaymentLinkStatus::Paid->value, 'paid_at' => now(), 'paid_amount' => $amount]);
    }

    /** A "canceled" callback closes the attempt only; the customer may press Pay again. */
    public function handleCanceled(PayseraWebhookEvent $event): void
    {
        if ($event->payseraOrderId) {
            PaymentLinkAttempt::where('paysera_order_id', $event->payseraOrderId)
                ->where('status', 'pending')
                ->update(['status' => 'canceled']);
        }
    }

    // ---- helpers -------------------------------------------------------------------------------

    /**
     * Book the money on the invoice. Returns a sentence for the admins when something needs a human
     * (balance already cleared, or smaller than the amount received), else null.
     */
    private function bookOnInvoice(CustomInvoice $invoice, string $received, string $reference): ?string
    {
        $balance = $invoice->balanceDue();

        if (bccomp($balance, '0', 2) <= 0) {
            return "{$received} {$invoice->currency} arrived for {$invoice->invoice_number}, which was already paid in full — refund it.";
        }

        $book = bccomp($received, $balance, 2) > 0 ? $balance : $received;

        try {
            app(CustomInvoiceService::class)->recordPayment($invoice, $book, now(), 'online', $reference, 'Paid online through a payment link');
        } catch (\Throwable $e) {
            Log::critical('Payment link: money received but could not be recorded on the invoice', [
                'invoice' => $invoice->invoice_number, 'amount' => $received, 'error' => $e->getMessage(),
            ]);

            return "{$received} {$invoice->currency} arrived for {$invoice->invoice_number} but could not be recorded ({$e->getMessage()}). Record it by hand.";
        }

        return $book !== $received
            ? "{$received} {$invoice->currency} arrived for {$invoice->invoice_number}, but only {$book} was still due — refund the difference."
            : null;
    }

    /** Tell the admins about money that needs a human, or about a paid stand-alone link nobody else will see. */
    private function alertAdmins(PaymentLink $link, ?string $issue): void
    {
        if ($issue === null && $link->payable_type !== null) {
            return;
        }

        try {
            app(AdminNotificationService::class)->createForAll(
                category: AdminNotificationCategory::Orders,
                title: $issue !== null ? 'Payment link needs attention' : 'Payment link paid',
                detail: $issue ?? trim(($link->description ?: 'Payment link '.$link->ref).' · '.$link->paid_amount.' '.$link->currency.' received.'),
            );
        } catch (\Throwable $e) {
            Log::warning('Payment link: the admin notification could not be created', ['error' => $e->getMessage()]);
        }
    }

    /**
     * The existing active link when it still asks for this amount, otherwise a new one (the old ones are
     * closed so two live addresses never exist for one order or invoice).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function reuseOrIssue(string $payableType, int $payableId, string $amount, string $currency, array $attributes, ?int $adminId): PaymentLink
    {
        $active = PaymentLink::where('payable_type', $payableType)
            ->where('payable_id', $payableId)
            ->where('status', PaymentLinkStatus::Active)
            ->get();

        $same = $active->first(fn (PaymentLink $l): bool => ! $l->isExpired()
            && bccomp((string) $l->amount, $amount, 2) === 0
            && $l->currency === $currency);

        if ($same) {
            return $same;
        }

        foreach ($active as $old) {
            $this->cancel($old);
        }

        return $this->create($payableType, $payableId, $amount, $currency, $attributes, $adminId);
    }

    /** @param  array<string, mixed>  $attributes */
    private function create(?string $payableType, ?int $payableId, string $amount, string $currency, array $attributes, ?int $adminId): PaymentLink
    {
        for ($try = 0; $try < 3; $try++) {
            try {
                return PaymentLink::create($attributes + [
                    'ref' => Str::random(12),
                    'payable_type' => $payableType,
                    'payable_id' => $payableId,
                    'amount' => $amount,
                    'currency' => $currency,
                    'status' => PaymentLinkStatus::Active,
                    'created_by' => $adminId,
                ]);
            } catch (UniqueConstraintViolationException $e) {
                // a 12-character ref collided: draw another
            }
        }

        throw new \RuntimeException('Could not create a payment link.');
    }

    /** When an order's link stops working: the moment the unpaid-order sweep would cancel the order. */
    public function orderDeadline(Order $order): Carbon
    {
        $hours = (int) ($order->payment_method === PaymentMethod::BankTransfer
            ? settings('orders.bank_transfer_expiry_hours', 48)
            : settings('orders.online_payment_expiry_hours', 24));

        return $hours > 0
            ? Carbon::instance($order->created_at)->addHours($hours)
            : now()->addDays($this->validityDays());
    }

    private function validityDays(): int
    {
        return max(1, (int) settings('orders.payment_link_validity_days', 30));
    }

    private function locale(?string $locale): string
    {
        return in_array($locale, self::LOCALES, true) ? $locale : 'en';
    }
}
