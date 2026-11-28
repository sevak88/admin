<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    /**
     * The badge colour lists and the dashboard use for each status.
     *
     * @return array<string, string>
     */
    public static function colors(): array
    {
        return [
            'pending' => 'amber',
            'paid' => 'blue',
            'shipped' => 'purple',
            'delivered' => 'green',
            'cancelled' => 'gray',
            'refunded' => 'red',
        ];
    }
}
