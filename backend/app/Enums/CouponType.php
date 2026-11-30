<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CouponType: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Percent = 'percent';
    case Fixed = 'fixed';
    case FreeDelivery = 'free_delivery';

    public function getColor(): string
    {
        return match ($this) {
            self::Percent => 'primary',
            self::Fixed => 'info',
            self::FreeDelivery => 'success',
        };
    }
}
