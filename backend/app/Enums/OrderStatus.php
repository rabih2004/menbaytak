<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum OrderStatus: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case PendingPayment = 'pending_payment';
    case Scheduled = 'scheduled';
    case Placed = 'placed';
    case Accepted = 'accepted';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case PickedUp = 'picked_up';
    case OnTheWay = 'on_the_way';
    case Delivered = 'delivered';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Failed = 'failed';

    public function getColor(): string
    {
        return match ($this) {
            self::PendingPayment => 'gray',
            self::Scheduled => 'gray',
            self::Placed => 'warning',
            self::Accepted => 'info',
            self::Preparing => 'info',
            self::Ready => 'primary',
            self::PickedUp => 'primary',
            self::OnTheWay => 'primary',
            self::Delivered => 'success',
            self::Rejected => 'danger',
            self::Cancelled => 'danger',
            self::Failed => 'danger',
        };
    }

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PendingPayment => [self::Placed, self::Scheduled, self::Cancelled],
            self::Scheduled => [self::Placed, self::Cancelled],
            self::Placed => [self::Accepted, self::Rejected, self::Cancelled],
            self::Accepted => [self::Preparing, self::Cancelled],
            self::Preparing => [self::Ready, self::Cancelled],
            self::Ready => [self::PickedUp, self::Delivered, self::Cancelled], // Delivered directly for self-pickup
            self::PickedUp => [self::OnTheWay, self::Failed],
            self::OnTheWay => [self::Delivered, self::Failed],
            self::Failed => [self::OnTheWay, self::Cancelled],
            self::Delivered, self::Rejected, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Delivered, self::Rejected, self::Cancelled], true);
    }

    /** The customer can cancel without support until the kitchen accepts. */
    public function customerCanCancel(): bool
    {
        return in_array($this, [self::PendingPayment, self::Scheduled, self::Placed], true);
    }

    /** @return list<self> */
    public static function active(): array
    {
        return [self::Placed, self::Accepted, self::Preparing, self::Ready, self::PickedUp, self::OnTheWay];
    }
}
