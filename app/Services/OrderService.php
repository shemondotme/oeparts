<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTransactionStatus;
use App\Events\OrderStatusChanged;
use App\Jobs\SendOrderStatusEmail;
use App\Jobs\SendTrackingUpdateEmail;
use App\Models\CouponUsage;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderShipment;
use App\Models\OrderStatusHistory;
use App\Services\Instance\SafeMode;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * OrderService — centralizes order lifecycle management. Order *creation*
 * lives in CheckoutService::createOrder() (the only live checkout path); this
 * class covers everything that happens to an order after it exists.
 *
 * Responsibilities:
 *  - Handle status transitions with validation
 *  - Log status changes to order_status_history
 *  - Generate invoice numbers
 *  - Recalculate order totals after an admin edits line items
 *
 * Status flow:
 *   pending       → paid, processing, shipped, delivered, cancelled
 *   paid          → processing, shipped, delivered, cancelled
 *   processing    → shipped, delivered, cancelled
 *   shipped       → delivered
 *   delivered     → refund_requested
 *   refund_requested → refunded
 *   refunded/cancelled → (terminal — no outgoing transitions)
 */
class OrderService
{
    public function __construct(
        private SequenceService $sequenceService,
    ) {}

    /**
     * Transition an order to a new status with validation.
     *
     * @param  bool  $notifyCustomer  Set false when the caller already sends its own,
     *                                more specific email for this exact transition.
     * @return bool True if transition was applied
     *
     * @throws \InvalidArgumentException if the transition is not allowed
     */
    public function transitionStatus(Order $order, OrderStatus $newStatus, ?string $note = null, ?int $adminId = null, bool $notifyCustomer = true): bool
    {
        $oldStatus = $order->status;

        if (! $this->isTransitionAllowed($oldStatus, $newStatus)) {
            throw new \InvalidArgumentException(
                "Status transition from {$oldStatus->value} to {$newStatus->value} is not allowed."
            );
        }

        $result = DB::transaction(function () use ($order, $oldStatus, $newStatus, $note, $adminId, $notifyCustomer) {
            $order->update(['status' => $newStatus]);

            $this->logStatusChange($order, $oldStatus, $newStatus, $note, $adminId);

            OrderStatusChanged::dispatch($order, $oldStatus, $newStatus);

            if ($notifyCustomer) {
                // dispatch() runs synchronously on the 'sync' queue connection
                // (local dev, and some shared-hosting installs),
                // so a real SMTP failure throws right here — and since this
                // whole method runs inside DB::transaction(), an unguarded
                // throw would roll back the status transition itself just
                // because the notification email failed to send. Confirmed
                // live (real refund-request submission against a broken local
                // SMTP config threw the exact same class of error elsewhere
                // in this flow). The status change must persist regardless.
                try {
                    SendOrderStatusEmail::dispatch($order, $oldStatus, $newStatus);
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            // Auto-generate invoice number when order becomes paid
            if ($newStatus === OrderStatus::Paid) {
                $this->ensureInvoiceNumber($order);
            }

            return true;
        });

        // Runs after the transaction commits — an outbound HTTP call to
        // Airwallex has no business holding a DB transaction/row locks open.
        // Never blocks or throws back to the caller: the order has already
        // physically shipped either way, so a capture failure here needs an
        // admin's attention (logged), not a rolled-back shipment.
        if ($result && $newStatus === OrderStatus::Shipped) {
            $this->captureAuthorizedAirwallexPaymentIfAny($order);
        }

        return $result;
    }

    /**
     * Record one parcel of an order. $items is [order_item_id => quantity]; a line can leave in several parcels, but
     * never more than was ordered. The first parcel also fills the order's own tracking number and carrier, so the
     * customer pages and the single-parcel email keep working.
     *
     * @param  array{carrier_id?: int|null, tracking_number?: string|null, shipped_at?: mixed, note?: string|null}  $attrs
     * @param  array<int|string, int|string>  $items
     *
     * @throws \InvalidArgumentException when a quantity is zero, a line is not of this order or more than the open quantity
     */
    public function createShipment(Order $order, array $attrs, array $items, bool $emailTracking = false, bool $markShipped = false, ?int $adminId = null): OrderShipment
    {
        $items = collect($items)->map(fn ($q) => (int) $q)->filter(fn (int $q) => $q > 0);

        if ($items->isEmpty()) {
            throw new \InvalidArgumentException('Pick at least one item for the parcel.');
        }

        $shipment = DB::transaction(function () use ($order, $attrs, $items) {
            $lines = OrderItem::where('order_id', $order->id)->whereIn('id', $items->keys())->lockForUpdate()->get()->keyBy('id');

            foreach ($items as $itemId => $qty) {
                $line = $lines->get($itemId);
                if (! $line) {
                    throw new \InvalidArgumentException("Item #{$itemId} is not part of this order.");
                }
                $open = $line->quantity - $line->shippedQuantity();
                if ($qty > $open) {
                    throw new \InvalidArgumentException("{$line->oem_number_snapshot}: only {$open} left to ship, {$qty} entered.");
                }
            }

            $shipment = $order->shipments()->create([
                'carrier_id' => $attrs['carrier_id'] ?? null,
                'tracking_number' => $attrs['tracking_number'] ?? null,
                'shipped_at' => $attrs['shipped_at'] ?? now(),
                'note' => $attrs['note'] ?? null,
            ]);

            foreach ($items as $itemId => $qty) {
                $shipment->items()->create(['order_item_id' => $itemId, 'quantity' => $qty]);
            }

            if (blank($order->tracking_number) && filled($shipment->tracking_number)) {
                $order->forceFill(['tracking_number' => $shipment->tracking_number, 'carrier_id' => $shipment->carrier_id ?? $order->carrier_id])->save();
            }

            return $shipment;
        });

        if ($emailTracking) {
            $this->emailShipment($shipment);
        }

        if ($markShipped && $order->status !== OrderStatus::Shipped) {
            $this->overrideStatus($order->refresh(), OrderStatus::Shipped, 'Parcel '.($shipment->tracking_number ?: '#'.$shipment->id).' sent', $adminId, notifyCustomer: false);
        }

        return $shipment;
    }

    /** Email the tracking details of one parcel to the customer. */
    public function emailShipment(OrderShipment $shipment): void
    {
        $order = $shipment->order;

        if ($order === null) {
            return;
        }

        SendTrackingUpdateEmail::dispatch($order, null, $shipment);
        $shipment->forceFill(['tracking_emailed_at' => now()])->save();
    }

    /**
     * Keep the coupon-usage record in step when an admin changes the coupon of an order: the old record goes, a record
     * for the new coupon is written (limits are not checked — the admin decided), so usage counts and per-customer
     * limits stay true.
     */
    public function syncCouponUsage(Order $order): void
    {
        $couponId = $order->coupon_id;

        CouponUsage::where('order_id', $order->id)
            ->when($couponId, fn ($q) => $q->where('coupon_id', '!=', $couponId), fn ($q) => $q)
            ->delete();

        if ($couponId) {
            CouponUsage::updateOrCreate(
                ['order_id' => $order->id, 'coupon_id' => $couponId],
                ['user_id' => $order->user_id, 'used_at' => $order->created_at ?? now()],
            );
        }
    }

    /**
     * Admin override: move an order to ANY status, forwards or backwards (re-open a cancelled order, undo a
     * shipment, mark a pending order delivered …). The normal customer-facing flow keeps its strict rules in
     * transitionStatus(); this is the back-office escape hatch, so it only needs a reason.
     *
     * The change is always written to the status history with the reason. $runSideEffects decides whether the
     * same follow-ups as a normal change happen: stock put back when cancelling or refunding (and taken again when
     * re-opening), card hold release / refund queueing on cancel, invoice number when paid, card capture when shipped.
     *
     * @return bool False when the order already has that status (nothing done)
     */
    public function overrideStatus(Order $order, OrderStatus $newStatus, string $reason, ?int $adminId = null, bool $notifyCustomer = false, bool $runSideEffects = true): bool
    {
        $oldStatus = $order->status;
        if ($oldStatus === $newStatus) {
            return false;
        }

        $ended = [OrderStatus::Cancelled, OrderStatus::Refunded];

        DB::transaction(function () use ($order, $oldStatus, $newStatus, $reason, $adminId, $notifyCustomer, $runSideEffects, $ended) {
            $order->update(['status' => $newStatus]);

            $this->logStatusChange($order, $oldStatus, $newStatus, 'Manual change: '.$reason, $adminId);

            if ($runSideEffects) {
                // Listeners: stock back when cancelled/refunded, card hold release + refund queue on cancel, activity log.
                OrderStatusChanged::dispatch($order, $oldStatus, $newStatus);

                // Re-opening an order that had ended: its parts are sold again.
                if (in_array($oldStatus, $ended, true) && ! in_array($newStatus, $ended, true)) {
                    foreach ($order->items()->with('product')->get() as $item) {
                        if ($item->product && $item->product->is_in_stock) {
                            $item->product->update(['is_in_stock' => false]);
                        }
                    }
                }

                if ($newStatus === OrderStatus::Paid) {
                    $this->ensureInvoiceNumber($order);
                }
            }

            if ($notifyCustomer) {
                try {
                    SendOrderStatusEmail::dispatch($order, $oldStatus, $newStatus);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        });

        if ($runSideEffects && $newStatus === OrderStatus::Shipped) {
            $this->captureAuthorizedAirwallexPaymentIfAny($order);
        }

        return true;
    }

    /**
     * The whole point of authorize-now/capture-later: hold funds while an
     * order might still get cancelled or turn out unfulfillable, only
     * actually take the money once it's guaranteed to go out the door. Every
     * order-shipped transition (admin "Change Status", the Awaiting
     * Confirmation widget, bulk actions — all of them funnel through
     * transitionStatus()) checks for a still-held Airwallex payment here.
     * A no-op for orders paid via auto-capture (nothing Authorized to find)
     * or any other gateway.
     */
    private function captureAuthorizedAirwallexPaymentIfAny(Order $order): void
    {
        $payment = $order->payments()
            ->where('gateway', PaymentGateway::Airwallex)
            ->where('status', PaymentTransactionStatus::Authorized)
            ->latest()
            ->first();

        if (! $payment) {
            return;
        }

        // A payment copied from the real shop must never be captured from a copy: that would take real money for an
        // order that only exists as a test. Quietly skipped, with a note for whoever wonders why it was not captured.
        if (app(SafeMode::class)->isCopiedPayment((int) $payment->getKey())) {
            Log::notice('Auto-capture skipped: this payment was copied from the real shop and this site is a copy', [
                'order_id' => $order->id,
                'payment_id' => $payment->id,
            ]);

            return;
        }

        try {
            app(PaymentService::class)->captureAirwallexPayment($payment);
        } catch (\Throwable $e) {
            Log::error('Auto-capture on ship failed — payment remains authorized, needs manual capture', [
                'order_id' => $order->id,
                'payment_id' => $payment->id,
                'error' => $e->getMessage(),
            ]);
            report($e);
        }
    }

    /**
     * Give the order its sequential invoice number if it has none yet.
     *
     * The number is the legal identifier of the invoice, so it must exist the
     * moment the money is confirmed — and it must be assigned exactly once.
     * The row is re-read under a lock so two concurrent payment callbacks
     * (webhook retry + admin confirm) cannot both draw a number from the
     * sequence. Any invoice PDF cached before the number existed is dropped so
     * the next download shows it.
     *
     * @return string|null The order's invoice number (null only if the sequence failed)
     */
    public function ensureInvoiceNumber(Order $order): ?string
    {
        if (filled($order->invoice_number)) {
            return $order->invoice_number;
        }

        DB::transaction(function () use ($order) {
            $fresh = Order::where('id', $order->id)->lockForUpdate()->first();

            if ($fresh && blank($fresh->invoice_number)) {
                $fresh->update(['invoice_number' => $this->sequenceService->nextInvoiceNumber()]);
            }

            $order->invoice_number = $fresh?->invoice_number;
            $order->syncOriginalAttribute('invoice_number');
        });

        app(InvoiceService::class)->forget($order);

        return $order->invoice_number;
    }

    /**
     * Mark payment as failed.
     */
    public function markPaymentFailed(Order $order, ?string $reference = null): void
    {
        try {
            $order->update([
                'payment_status' => PaymentStatus::Failed,
                'payment_reference' => $reference ?? $order->payment_reference,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to mark payment as failed', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Cancel an order if allowed.
     */
    public function cancelOrder(Order $order, ?string $note = null, ?int $adminId = null): bool
    {
        if ($note !== null && mb_strlen($note) > 1000) {
            throw new \InvalidArgumentException('Cancellation reason must not exceed 1000 characters.');
        }

        return $this->transitionStatus($order, OrderStatus::Cancelled, $note, $adminId);
    }

    /**
     * Check if a status transition is valid per the defined flow.
     */
    public function isTransitionAllowed(OrderStatus $oldStatus, OrderStatus $newStatus): bool
    {
        $allowed = [
            OrderStatus::Pending->value => [
                OrderStatus::Paid, OrderStatus::Processing, OrderStatus::Shipped,
                OrderStatus::Delivered, OrderStatus::Cancelled,
            ],
            OrderStatus::Paid->value => [
                OrderStatus::Processing, OrderStatus::Shipped,
                OrderStatus::Delivered, OrderStatus::Cancelled,
            ],
            OrderStatus::Processing->value => [
                OrderStatus::Shipped, OrderStatus::Delivered, OrderStatus::Cancelled,
            ],
            OrderStatus::Shipped->value => [OrderStatus::Delivered],
            OrderStatus::Delivered->value => [OrderStatus::RefundRequested],
            OrderStatus::RefundRequested->value => [OrderStatus::Refunded],
            OrderStatus::Refunded->value => [],
            OrderStatus::Cancelled->value => [],
        ];

        return in_array($newStatus, $allowed[$oldStatus->value] ?? [], true);
    }

    /**
     * Recalculate an order's money totals from its line items after an admin edits them.
     *
     * Modes:
     *  - 'items' (default, the long-standing behaviour): only subtotal and grand total are re-derived; shipping,
     *    VAT, fees and discount stay as stored.
     *  - 'items_vat': as above, and the VAT is re-derived too, at the rate the order already carries (its stored VAT
     *    divided by its old taxable amount; snapped to the destination's standard rate when that is within 0.1).
     *    A line added to an order therefore no longer leaves the old VAT behind.
     *  - 'full': everything is re-derived like a new admin order — discount (coupon rules), shipping (the method's
     *    rate and free threshold), VAT (destination, VAT-exempt) and the urgent/handling fees as stored.
     *
     * Grand total = (subtotal − discount) + shipping + fees + VAT, floored at 0.00.
     */
    public function recalculateTotals(Order $order, string $mode = 'items'): void
    {
        $subtotal = '0.00';
        foreach ($order->items()->get(['total_price']) as $item) {
            $subtotal = bcadd($subtotal, (string) $item->total_price, 2);
        }

        $values = $mode === 'full' ? $this->fullTotals($order) : $this->keptTotals($order, $subtotal, $mode === 'items_vat');

        $order->forceFill($values)->save();
    }

    /** @return array<string, string> */
    private function keptTotals(Order $order, string $subtotal, bool $rederiveVat): array
    {
        $discount = (string) $order->discount_amount;
        $fees = bcadd((string) $order->urgent_processing_fee, (string) $order->handling_fee, 2);
        $vat = (string) $order->vat_amount;

        if ($rederiveVat) {
            $oldBase = bcadd(bcadd(bcsub((string) $order->subtotal, $discount, 2), (string) $order->shipping_cost, 2), $fees, 2);
            $calculator = app(AdminOrderCalculator::class);
            $standard = $calculator->vatRate($order->shipping_country_code, (bool) $order->vat_exempt)['rate'];

            $rate = bccomp($oldBase, '0.00', 2) === 1
                ? bcdiv(bcmul((string) $order->vat_amount, '100', 6), $oldBase, 2)
                : $standard;
            if (abs((float) $rate - (float) $standard) < 0.1) {
                $rate = $standard;
            }

            $newBase = bcadd(bcadd($this->nonNegative(bcsub($subtotal, $discount, 2)), (string) $order->shipping_cost, 2), $fees, 2);
            $vat = bcmul($newBase, bcdiv($rate, '100', 4), 2);
        }

        $grand = bcadd(bcadd(bcadd($this->nonNegative(bcsub($subtotal, $discount, 2)), (string) $order->shipping_cost, 2), $fees, 2), $vat, 2);

        return ['subtotal' => $subtotal, 'vat_amount' => $vat, 'grand_total' => $grand];
    }

    /** @return array<string, string> */
    private function fullTotals(Order $order): array
    {
        $r = $this->calculateFull($order, $order->shipping_country_code, $order->shipping_method_id, $order->coupon_id, (bool) $order->vat_exempt, (string) $order->urgent_processing_fee, (string) $order->handling_fee);

        return Arr::only($r, ['subtotal', 'discount_amount', 'shipping_cost', 'vat_amount', 'grand_total']);
    }

    /**
     * What the totals of this order's items come to with the given destination, method, coupon and fees — pure
     * arithmetic, nothing is saved. Used by the order edit page to refill the totals from unsaved form values.
     *
     * @return array{subtotal: string, discount_amount: string, shipping_cost: string, vat_amount: string, grand_total: string, vat_rate: string, vat_reason: string, warnings: list<string>}
     */
    public function calculateFull(Order $order, ?string $country, ?int $shippingMethodId, ?int $couponId, bool $vatExempt, string $urgentFee = '0.00', string $handlingFee = '0.00'): array
    {
        $items = $order->items()->get(['quantity', 'unit_price'])->map(fn ($i): array => ['quantity' => $i->quantity, 'unit_price' => $i->unit_price])->all();

        return app(AdminOrderCalculator::class)->compute(
            $items, $country, $shippingMethodId, $couponId,
            $order->user_id ? (int) $order->user_id : null, $order->guest_email ?: null,
            $vatExempt, $urgentFee, $handlingFee,
        );
    }

    private function nonNegative(string $value): string
    {
        return bccomp($value, '0.00', 2) === -1 ? '0.00' : $value;
    }

    /**
     * Log a status change to the order_status_history table.
     */
    private function logStatusChange(Order $order, ?OrderStatus $oldStatus, OrderStatus $newStatus, ?string $note = null, ?int $adminId = null): void
    {
        OrderStatusHistory::create([
            'order_id' => $order->id,
            'admin_id' => $adminId,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'note' => $note,
        ]);
    }
}
