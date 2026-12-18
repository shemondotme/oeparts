<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One parcel of an order: its carrier, tracking number and the items (with quantities) inside it.
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $carrier_id
 * @property string|null $tracking_number
 * @property Carbon|null $shipped_at
 * @property Carbon|null $tracking_emailed_at
 * @property string|null $note
 * @property-read Order|null $order
 * @property-read Carrier|null $carrier
 * @property-read Collection<int, OrderShipmentItem> $items
 */
class OrderShipment extends Model
{
    protected $fillable = ['order_id', 'carrier_id', 'tracking_number', 'shipped_at', 'tracking_emailed_at', 'note'];

    protected $casts = [
        'shipped_at' => 'datetime',
        'tracking_emailed_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function carrier(): BelongsTo
    {
        return $this->belongsTo(Carrier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderShipmentItem::class);
    }

    public function getTrackingUrlAttribute(): ?string
    {
        $template = $this->carrier?->tracking_url;

        return $template && $this->tracking_number
            ? str_replace('{tracking_number}', rawurlencode($this->tracking_number), $template)
            : null;
    }
}
