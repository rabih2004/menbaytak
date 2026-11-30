<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum DeliveryStatus: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Pending = 'pending';
    case Offering = 'offering';
    case Broadcast = 'broadcast';
    case NeedsAdmin = 'needs_admin';
    case Assigned = 'assigned';
    case AtKitchen = 'at_kitchen';
    case PickedUp = 'picked_up';
    case AtCustomer = 'at_customer';
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'gray',
            self::Offering => 'warning',
            self::Broadcast => 'warning',
            self::NeedsAdmin => 'danger',
            self::Assigned => 'info',
            self::AtKitchen => 'info',
            self::PickedUp => 'primary',
            self::AtCustomer => 'primary',
            self::Delivered => 'success',
            self::Failed => 'danger',
            self::Cancelled => 'gray',
        };
    }
}
