<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum Fulfilment: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Delivery = 'delivery';
    case Pickup = 'pickup';

    public function getColor(): string
    {
        return match ($this) {
            self::Delivery => 'primary',
            self::Pickup => 'info',
        };
    }
}
