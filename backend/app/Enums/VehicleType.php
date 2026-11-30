<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum VehicleType: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Motorcycle = 'motorcycle';
    case Car = 'car';
    case Bicycle = 'bicycle';

    public function getColor(): string
    {
        return match ($this) {
            self::Motorcycle => 'primary',
            self::Car => 'info',
            self::Bicycle => 'success',
        };
    }
}
