<?php

namespace App\Enums;

enum PaymentLinkStatus: string
{
    case Active = 'active';
    case Paid = 'paid';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Paid => 'Paid',
            self::Expired => 'Expired',
            self::Cancelled => 'Cancelled',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'info',
            self::Paid => 'success',
            self::Expired => 'gray',
            self::Cancelled => 'danger',
        };
    }
}
