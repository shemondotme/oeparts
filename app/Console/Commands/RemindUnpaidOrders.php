<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Enums\PaymentGateway;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTransactionStatus;
use App\Mail\OrderPaymentReminder;
use App\Models\Order;
use App\Services\PaymentService;
use App\Services\Payments\PaymentLinkService;
use App\Services\Payments\PayseraGateway;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Sends ONE reminder email to the customer of an unpaid order, a few hours before oeparts:orders:expire-unpaid
 * would cancel it (Settings → Store Operations → Orders Policy):
 *
 *  - card / Paysera orders: a "Pay now" button (the order's payment link);
 *  - bank-transfer orders: the bank details and the payment reference.
 *
 * Each order is claimed (orders.payment_reminder_sent_at) before anything is sent, so an hourly run, a second
 * server or a retry can never email the same order twice; a failed send releases the claim. A limit of 0 for a
 * payment kind (it is never cancelled automatically) means it never gets a reminder either.
 */
class RemindUnpaidOrders extends Command
{
    protected $signature = 'oeparts:orders:remind-unpaid';

    protected $description = 'Email one payment reminder to customers of unpaid orders shortly before they are cancelled (Settings → Orders Policy)';

    public function handle(PaymentLinkService $links, PayseraGateway $gateway, PaymentService $payments): int
    {
        if (! filter_var(settings('orders.payment_reminder_enabled', true), FILTER_VALIDATE_BOOLEAN)) {
            $this->info('Order payment reminders are switched off in Settings; nothing to do.');

            return self::SUCCESS;
        }

        $before = max(1, (int) settings('orders.payment_reminder_hours_before', 6));

        $sent = $this->sweep([PaymentMethod::Card, PaymentMethod::Paysera], (int) settings('orders.online_payment_expiry_hours', 24), $before, false, $links, $gateway, $payments)
            + $this->sweep([PaymentMethod::BankTransfer], (int) settings('orders.bank_transfer_expiry_hours', 48), $before, true, $links, $gateway, $payments);

        $this->info("Sent {$sent} payment reminder(s).");

        return self::SUCCESS;
    }

    /** @param  array<int, PaymentMethod>  $methods */
    private function sweep(array $methods, int $limitHours, int $before, bool $bank, PaymentLinkService $links, PayseraGateway $gateway, PaymentService $payments): int
    {
        if ($limitHours <= 0) {
            return 0;
        }

        // The reminder goes out $before hours ahead of the cancellation; for a very short limit, halfway through it.
        $sendAfterMinutes = (int) round(($limitHours > $before ? $limitHours - $before : $limitHours / 2) * 60);

        $sent = 0;

        Order::query()
            ->where('status', OrderStatus::Pending)
            ->whereIn('payment_method', $methods)
            ->where('payment_status', '!=', PaymentStatus::Paid)
            ->whereNull('payment_reminder_sent_at')
            ->where('created_at', '<=', now()->subMinutes($sendAfterMinutes))
            ->where('created_at', '>', now()->subHours($limitHours)) // not already past its limit: the sweep cancels those
            ->whereDoesntHave('payments', fn ($q) => $q->whereIn('status', [PaymentTransactionStatus::Authorized, PaymentTransactionStatus::Captured]))
            // A customer who already uploaded proof of a transfer has done their part: do not nag.
            ->when($bank, fn ($q) => $q->whereDoesntHave('payments', fn ($p) => $p
                ->where('gateway', PaymentGateway::BankTransfer)
                ->whereNotNull('gateway_response->proof_path')))
            ->chunkById(100, function ($orders) use (&$sent, $bank, $links, $gateway, $payments): void {
                foreach ($orders as $order) {
                    if ($this->remind($order, $bank, $links, $gateway, $payments)) {
                        $sent++;
                        $this->info("Reminder sent for order {$order->order_number}.");
                    }
                }
            });

        return $sent;
    }

    private function remind(Order $order, bool $bank, PaymentLinkService $links, PayseraGateway $gateway, PaymentService $payments): bool
    {
        $to = $order->recipientEmail();

        // An online order can only be paid through the link, which needs the payment provider to be reachable.
        if (blank($to) || (! $bank && ! $gateway->isReady())) {
            return false;
        }

        $claimed = Order::whereKey($order->id)->whereNull('payment_reminder_sent_at')->update(['payment_reminder_sent_at' => now()]);
        if ($claimed !== 1) {
            return false; // another run got there first
        }

        try {
            $details = null;
            $link = null;

            if ($bank) {
                $details = $payments->getBankTransferDetails($order);
            } else {
                $link = $links->issueForOrder($order);
            }

            Mail::to($to)->send(new OrderPaymentReminder(
                $order,
                $link ? $links->url($link) : null,
                $details,
                $links->orderDeadline($order),
                $order->mailLocale(),
            ));

            if ($link) {
                $links->recordSent($link);
            }

            return true;
        } catch (\Throwable $e) {
            Order::whereKey($order->id)->update(['payment_reminder_sent_at' => null]);
            Log::warning('Order payment reminder failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            $this->error("Order {$order->order_number} could not be reminded: {$e->getMessage()}");

            return false;
        }
    }
}
