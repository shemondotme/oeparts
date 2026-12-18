<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Support\LocaleRegistry;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use HasFactory, SoftDeletes;

    /** Fields never written to the change log (noise, or logged elsewhere with a reason). */
    private const AUDIT_IGNORE = ['updated_at', 'status'];

    protected static function booted(): void
    {
        // Every change an admin makes to an order is written to the activity log (who, what, old → new), so
        // "who changed the address / the amount?" always has an answer. Status changes are logged by the status
        // workflow itself, together with the reason.
        static::updated(function (Order $order): void {
            $changes = collect($order->getChanges())->except(self::AUDIT_IGNORE);
            if ($changes->isEmpty()) {
                return;
            }

            try {
                ActivityLog::create([
                    'admin_id' => auth('admin')->id(),
                    'action' => 'order_updated',
                    'model_type' => self::class,
                    'model_id' => $order->id,
                    'old_values' => $changes->map(fn ($v, $k) => $order->getRawOriginal($k))->all(),
                    'new_values' => $changes->map(fn ($v) => $v)->all(),
                    'ip_address' => request()->ip(),
                ]);
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    protected $fillable = [
        'order_number', 'user_id', 'guest_email',
        'status', 'payment_method', 'payment_status', 'payment_reference', 'locale',
        'subtotal', 'discount_amount', 'shipping_cost', 'vat_amount', 'grand_total',
        'coupon_id', 'shipping_method_id',
        'shipping_method_name_snapshot', 'shipping_estimated_days_min', 'shipping_estimated_days_max',
        'shipping_name', 'shipping_address_line1', 'shipping_address_line2', 'shipping_city',
        'shipping_state', 'shipping_postal_code', 'shipping_country_code', 'customer_phone',
        'billing_name', 'billing_address_line1', 'billing_address_line2', 'billing_city',
        'billing_state', 'billing_postal_code', 'billing_country_code',
        'is_b2b', 'company_name', 'vat_number', 'vat_exempt',
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_content',
        'customer_note', 'ip_address', 'tracking_number', 'carrier', 'carrier_id',
        'urgent_processing', 'urgent_processing_fee', 'handling_fee', 'invoice_number',
    ];

    protected $casts = [
        'status' => OrderStatus::class,
        'payment_method' => PaymentMethod::class,
        'payment_status' => PaymentStatus::class,
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'shipping_cost' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'urgent_processing_fee' => 'decimal:2',
        'handling_fee' => 'decimal:2',
        'is_b2b' => 'boolean',
        'vat_exempt' => 'boolean',
        'urgent_processing' => 'boolean',
    ];

    /**
     * The language this order's emails are written in: the storefront language
     * it was placed in, if that language is still active; otherwise the site
     * default (never an unknown code, which would render raw translation keys).
     */
    public function mailLocale(): string
    {
        $locale = (string) $this->locale;

        return $locale !== '' && in_array($locale, LocaleRegistry::codes(), true)
            ? $locale
            : LocaleRegistry::defaultCode();
    }

    /** Where order emails go: the account's email, else the guest-checkout email. */
    public function recipientEmail(): ?string
    {
        $user = $this->user;

        return $user instanceof User && filled($user->email) ? $user->email : $this->guest_email;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function shippingMethod(): BelongsTo
    {
        return $this->belongsTo(ShippingMethod::class);
    }

    /**
     * The Carrier record fulfilling this order. Named shippingCarrier because
     * the legacy free-text `carrier` column occupies the `carrier` attribute.
     */
    public function shippingCarrier(): BelongsTo
    {
        return $this->belongsTo(Carrier::class, 'carrier_id');
    }

    /**
     * Display name of the carrier: Carrier record first, then the legacy
     * free-text column for orders predating carrier_id.
     */
    public function getCarrierNameAttribute(): ?string
    {
        return $this->shippingCarrier?->name ?? ($this->carrier ?: null);
    }

    /**
     * Customer-facing tracking link, built from the carrier's URL template
     * ({tracking_number} placeholder). Null unless both parts are present.
     *
     * Was substituting the stale `{tracking_no}` token — confirmed live
     * during a frontend/UX audit that every real seeded carrier (DHL, DPD,
     * GLS, FedEx, UPS, Omniva, LP Express, Venipak — see
     * database/seeders/CarriersSeeder.php, the actual maintained source of
     * truth for this data) has always used `{tracking_number}` in its
     * template. `{tracking_no}` never matched, so this attribute silently
     * returned the template with the placeholder still literally in it —
     * a broken "track your package" link — for every real order, on every
     * carrier, since the carriers were seeded.
     */
    public function getTrackingUrlAttribute(): ?string
    {
        $template = $this->shippingCarrier?->tracking_url;

        if (! $template || ! $this->tracking_number) {
            return null;
        }

        return str_replace('{tracking_number}', rawurlencode($this->tracking_number), $template);
    }

    /**
     * The change log of this order (field edits and status overrides).
     *
     * @return HasMany<ActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class, 'model_id')->where('model_type', self::class)->latest('created_at');
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<OrderShipment, $this> */
    public function shipments(): HasMany
    {
        return $this->hasMany(OrderShipment::class)->orderBy('shipped_at');
    }

    /** @return HasMany<OrderNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(OrderNote::class);
    }

    /** @return HasMany<OrderStatusHistory, $this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class);
    }

    /**
     * The order's most recent payment attempt. An order can accumulate
     * several (a failed card attempt, then a retry; a switch from card to
     * Paysera), and a bare hasOne() returns an arbitrary — in practice the
     * OLDEST — row, so the return/waiting page kept looking at a stale
     * attempt and never saw the one that was actually paid.
     */
    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    // payments(): HasMany kept alongside payment() for cases where multiple
    // payment attempts or split payments exist. Use payment() for the primary
    // payment and payments() when querying all attempts.
    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function refundRequest(): HasOne
    {
        return $this->hasOne(RefundRequest::class);
    }

    public function refundRequests(): HasMany
    {
        return $this->hasMany(RefundRequest::class);
    }

    public function couponUsage(): HasOne
    {
        return $this->hasOne(CouponUsage::class);
    }

    public function scopeByStatus($q, $status)
    {
        return $q->where('status', $status);
    }

    public function scopeRecent($q, $days = 30)
    {
        return $q->where('created_at', '>=', now()->subDays($days));
    }

    public function scopePaid($q)
    {
        return $q->where('payment_status', PaymentStatus::Paid->value);
    }

    public function scopeShipped($q)
    {
        return $q->where('status', OrderStatus::Shipped->value);
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->status->label();
    }

    public function getFormattedGrandTotalAttribute(): string
    {
        return bcmul($this->grand_total, '1', 2);
    }
}
