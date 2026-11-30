<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TicketCategory: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case MissingItem = 'missing_item';
    case WrongOrder = 'wrong_order';
    case Late = 'late';
    case FoodSafety = 'food_safety';
    case DriverBehaviour = 'driver_behaviour';
    case Payment = 'payment';
    case Other = 'other';

    public function getColor(): string
    {
        return match ($this) {
            self::MissingItem => 'warning',
            self::WrongOrder => 'warning',
            self::Late => 'warning',
            self::FoodSafety => 'danger',
            self::DriverBehaviour => 'danger',
            self::Payment => 'info',
            self::Other => 'gray',
        };
    }
}
