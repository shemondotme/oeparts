<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One Paysera order opened for a payment link (see the payment_links migration). */
class PaymentLinkAttempt extends Model
{
    protected $fillable = ['payment_link_id', 'paysera_order_id', 'payment_url', 'status', 'gateway_response'];

    protected $casts = [
        'gateway_response' => 'array',
    ];

    public function link(): BelongsTo
    {
        return $this->belongsTo(PaymentLink::class, 'payment_link_id');
    }
}
