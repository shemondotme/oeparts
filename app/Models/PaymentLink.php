<?php

namespace App\Models;

use App\Enums\PaymentLinkStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A stable pay address for an order, a custom invoice or a free-standing amount.
 *
 * The address is `{ref}-{signature}`: `ref` is stored (random, public), the signature is an HMAC of it under
 * the application key and is never stored. A copy of the database therefore cannot open a link, while a
 * reminder can rebuild the very same URL. Created and used through PaymentLinkService, never by hand.
 */
class PaymentLink extends Model
{
    public const PAYABLE_ORDER = 'order';

    public const PAYABLE_INVOICE = 'custom_invoice';

    public const TOKEN_PATTERN = '/^([A-Za-z0-9]{12})-([a-f0-9]{32})$/';

    protected $fillable = [
        'ref', 'payable_type', 'payable_id', 'amount', 'currency', 'description', 'payer_email', 'locale',
        'status', 'expires_at', 'sent_count', 'last_sent_at', 'created_by', 'paid_at', 'paid_amount', 'gateway_response',
    ];

    protected $casts = [
        'status' => PaymentLinkStatus::class,
        'amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'expires_at' => 'datetime',
        'last_sent_at' => 'datetime',
        'paid_at' => 'datetime',
        'gateway_response' => 'array',
    ];

    /** The part of the address nobody can guess without the application key. */
    public static function signatureFor(string $ref): string
    {
        return substr(hash_hmac('sha256', 'payment-link:'.$ref, (string) config('app.key')), 0, 32);
    }

    /** The token that goes into the URL. */
    public function token(): string
    {
        return $this->ref.'-'.self::signatureFor($this->ref);
    }

    /** The link a token names — null when it is malformed, unknown, or its signature does not match. */
    public static function findByToken(string $token): ?self
    {
        if (preg_match(self::TOKEN_PATTERN, $token, $m) !== 1) {
            return null;
        }

        if (! hash_equals(self::signatureFor($m[1]), $m[2])) {
            return null;
        }

        return self::query()->where('ref', $m[1])->first();
    }

    /** @return HasMany<PaymentLinkAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(PaymentLinkAttempt::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    /** The order or invoice this link settles; null for a free-standing amount. */
    public function payable(): Order|CustomInvoice|null
    {
        return match ($this->payable_type) {
            self::PAYABLE_ORDER => Order::find($this->payable_id),
            self::PAYABLE_INVOICE => CustomInvoice::find($this->payable_id),
            default => null,
        };
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** Can the customer still pay through it? */
    public function isUsable(): bool
    {
        return $this->status === PaymentLinkStatus::Active && ! $this->isExpired();
    }
}
