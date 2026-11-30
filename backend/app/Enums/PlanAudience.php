<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PlanAudience: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Kitchen = 'kitchen';
    case Driver = 'driver';

    public function getColor(): string
    {
        return match ($this) {
            self::Kitchen => 'primary',
            self::Driver => 'info',
        };
    }
}
